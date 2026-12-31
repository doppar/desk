<?php

namespace Doppar\Desk\Generator;

use PDO;

final class SchemaReader
{
    private const NOW = '/^\(?(current_timestamp|current_date|localtimestamp|now\(|datetime\(\s*\'now|date\(\s*\'now|statement_timestamp|transaction_timestamp|curdate|curtime|sysdate)/i';

    /**
     * @param PDO $pdo
     */
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Read every table of the database
     *
     * @return array<string, Table>
     */
    public function tables(): array
    {
        $tables = match ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => $this->mysql(),
            'pgsql' => $this->pgsql(),
            default => $this->sqlite(),
        };
        ksort($tables);

        return array_map(static fn(Table $table): Table => $table->referring(self::references($table, $tables)), $tables);
    }

    /**
     * Get the references of a table, with the ones that only the name of a column tells about
     *
     * @param Table $table
     * @param array<string, Table> $tables
     * @return array<string, Reference>
     */
    private static function references(Table $table, array $tables): array
    {
        $references = array_filter($table->references, static fn(Reference $reference): bool => isset($tables[$reference->table]));

        foreach ($table->columns as $name => $column) {
            $word = isset($references[$name]) || $table->keys === [$name] ? '' : (string) preg_replace('/_id$/', '', Names::snake($name), 1, $count);

            if ($word === '' || ($count ?? 0) === 0) {
                continue;
            }

            foreach (array_unique([$word, Names::plural($word)]) as $target) {
                $key = isset($tables[$target]) ? $tables[$target]->key() : null;

                if ($key !== null && ($key->kind === $column->kind || ($key->kind->isText() && $column->kind->isText()))) {
                    $references[$name] = new Reference($name, $target, $key->name);

                    break;
                }
            }
        }

        return array_filter(array_replace(array_fill_keys(array_keys($table->columns), null), $references));
    }

    /**
     * Read the tables of MySQL and MariaDB
     *
     * @return array<string, Table>
     */
    private function mysql(): array
    {
        $isMaria = str_contains(strtolower((string) $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION)), 'mariadb');
        $rows = $this->rows(
            'SELECT c.TABLE_NAME AS tab, c.COLUMN_NAME AS col, c.COLUMN_TYPE AS type, c.IS_NULLABLE AS nullable, c.COLUMN_DEFAULT AS preset, c.COLUMN_DEFAULT IS NULL AS blank, c.EXTRA AS extra, c.CHARACTER_MAXIMUM_LENGTH AS length, c.NUMERIC_SCALE AS scale'
            . ' FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME'
            . " WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE' ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION"
        );
        $indexes = $this->rows('SELECT TABLE_NAME AS tab, INDEX_NAME AS name, COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0 ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');
        $links = $this->rows('SELECT TABLE_NAME AS tab, CONSTRAINT_NAME AS name, COLUMN_NAME AS col, REFERENCED_TABLE_NAME AS target, REFERENCED_COLUMN_NAME AS target_col FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION');
        $keys = $unique = [];

        foreach ($indexes as $index) {
            if ($index['name'] === 'PRIMARY') {
                $keys[$index['tab']][] = $index['col'];
            } else {
                $unique[$index['tab']][$index['name']][] = $index['col'];
            }
        }

        $columns = [];

        foreach ($rows as $row) {
            $extra = strtolower($row['extra']);
            $kind = Kind::of($row['type']);
            $isGenerated = preg_match('/auto_increment|(virtual|stored|persistent) generated|\b(virtual|persistent)\b/', $extra) === 1;
            $isExpression = str_contains($extra, 'default_generated') || preg_match(self::NOW, $row['preset']) === 1;
            $default = $row['blank'] === '1' || $isExpression ? null : $row['preset'];

            if ($isMaria && $default !== null) {
                [$default, $isExpression] = self::preset($default);
            }

            $columns[$row['tab']][$row['col']] = new Column(
                $row['col'],
                $kind,
                $row['nullable'] === 'YES',
                $default,
                $isGenerated || $isExpression,
                $kind->isText() && is_numeric($row['length']) && (int) $row['length'] < 65535 ? (int) $row['length'] : null,
                $kind === Kind::Decimal && $row['scale'] !== '' ? (int) $row['scale'] : null,
                $kind === Kind::Options ? self::quoted($row['type']) : [],
                str_contains($row['type'], 'unsigned'),
                self::isAlone($row['col'], $unique[$row['tab']] ?? []),
            );
        }

        return self::build($columns, $keys, $links);
    }

    /**
     * Read the tables of PostgreSQL
     *
     * @return array<string, Table>
     */
    private function pgsql(): array
    {
        $rows = $this->rows(
            'SELECT c.relname AS tab, a.attname AS col, format_type(t.oid, a.atttypmod) AS type, format_type(b.oid, NULL) AS base, a.attnotnull AS required, pg_get_expr(d.adbin, d.adrelid) AS preset,'
            . " a.attidentity AS identity, a.attgenerated AS generated, information_schema._pg_char_max_length(a.atttypid, a.atttypmod) AS length, information_schema._pg_numeric_scale(a.atttypid, a.atttypmod) AS scale,"
            . ' (SELECT json_agg(e.enumlabel ORDER BY e.enumsortorder) FROM pg_enum e WHERE e.enumtypid = t.oid) AS options'
            . ' FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid JOIN pg_type t ON t.oid = a.atttypid LEFT JOIN pg_type b ON b.oid = t.typbasetype LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum'
            . " WHERE c.relnamespace = current_schema()::regnamespace AND c.relkind IN ('r', 'p') AND NOT c.relispartition AND a.attnum > 0 AND NOT a.attisdropped ORDER BY c.relname, a.attnum"
        );
        $constraints = $this->rows(
            'SELECT c.relname AS tab, k.conname AS name, k.contype AS type, a.attname AS col, f.relname AS target, b.attname AS target_col, CASE WHEN k.contype = \'c\' THEN pg_get_constraintdef(k.oid) END AS rule'
            . ' FROM pg_constraint k JOIN pg_class c ON c.oid = k.conrelid CROSS JOIN LATERAL unnest(k.conkey) WITH ORDINALITY AS u(num, pos) JOIN pg_attribute a ON a.attrelid = k.conrelid AND a.attnum = u.num'
            . ' LEFT JOIN pg_class f ON f.oid = k.confrelid AND f.relnamespace = c.relnamespace LEFT JOIN pg_attribute b ON b.attrelid = k.confrelid AND b.attnum = k.confkey[u.pos]'
            . " WHERE c.relnamespace = current_schema()::regnamespace AND k.contype IN ('p', 'u', 'f', 'c') ORDER BY c.relname, k.conname, u.pos"
        );
        $indexes = $this->rows(
            'SELECT c.relname AS tab, i.indexrelid::text AS name, a.attname AS col FROM pg_index i JOIN pg_class c ON c.oid = i.indrelid JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)'
            . ' WHERE c.relnamespace = current_schema()::regnamespace AND i.indisunique AND NOT i.indisprimary AND i.indpred IS NULL AND i.indexprs IS NULL'
        );
        $keys = $unique = $links = $rules = [];

        foreach ($constraints as $constraint) {
            if ($constraint['type'] === 'p') {
                $keys[$constraint['tab']][] = $constraint['col'];
            } elseif ($constraint['type'] === 'f') {
                $links[] = $constraint;
            } elseif ($constraint['type'] === 'c') {
                $rules[$constraint['tab']][$constraint['name']][$constraint['col']] = $constraint['rule'];
            }
        }

        foreach ($indexes as $index) {
            $unique[$index['tab']][$index['name']][] = $index['col'];
        }

        $columns = [];

        foreach ($rows as $row) {
            $options = json_decode($row['options'], true);
            $options = is_array($options) ? array_values(array_map(strval(...), array_filter($options, is_scalar(...)))) : self::allowed($row['col'], $rules[$row['tab']] ?? []);
            $kind = Kind::of($row['base'] === '' ? $row['type'] : $row['base']);
            $isGenerated = $row['identity'] !== '' || $row['generated'] !== '';
            [$default, $isExpression] = $isGenerated ? [null, true] : self::preset($row['preset']);
            $isList = str_ends_with($row['type'], '[]');

            $columns[$row['tab']][$row['col']] = new Column(
                $row['col'],
                match (true) {
                    $isList => Kind::Binary,
                    $options !== [] && ($kind->isText()) => Kind::Options,
                    default => $kind,
                },
                $row['required'] !== '1',
                $kind === Kind::Boolean && $default !== null ? ($default === 'true' ? '1' : '0') : $default,
                $isExpression,
                match (true) {
                    $row['type'] === 'uuid' => 36,
                    default => $row['length'] === '' ? null : (int) $row['length'],
                },
                $kind === Kind::Decimal && $row['scale'] !== '' ? (int) $row['scale'] : null,
                $kind->isText() ? $options : [],
                false,
                self::isAlone($row['col'], $unique[$row['tab']] ?? []),
            );
        }

        return self::build($columns, $keys, array_values(array_filter($links, static fn(array $link): bool => $link['target'] !== '')));
    }

    /**
     * Read the tables of SQLite
     *
     * @return array<string, Table>
     */
    private function sqlite(): array
    {
        $tables = $this->rows("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
        $names = array_column($tables, 'name', 'name');
        $names = array_combine(array_map(static fn(int|string $name): string => strtolower((string) $name), array_keys($names)), array_values($names));
        $columns = $keys = $links = [];

        foreach ($tables as ['name' => $table, 'sql' => $sql]) {
            if (preg_match('/^\s*CREATE\s+VIRTUAL/i', $sql) === 1) {
                continue;
            }

            $quoted = '"' . str_replace('"', '""', $table) . '"';
            $unique = [];

            foreach ($this->rows("PRAGMA index_list({$quoted})") as $index) {
                if ($index['unique'] === '1' && $index['partial'] === '0' && $index['origin'] !== 'pk') {
                    $unique[$index['name']] = array_column($this->rows('PRAGMA index_info("' . str_replace('"', '""', $index['name']) . '")'), 'name');
                }
            }

            $rows = array_values(array_filter($this->rows("PRAGMA table_xinfo({$quoted})"), static fn(array $row): bool => $row['hidden'] !== '1'));
            $primary = array_filter($rows, static fn(array $row): bool => $row['pk'] !== '0');
            usort($primary, static fn(array $one, array $two): int => (int) $one['pk'] <=> (int) $two['pk']);
            $keys[$table] = array_column($primary, 'name');

            foreach ($rows as $row) {
                $kind = Kind::of($row['type']);
                $isRowId = $keys[$table] === [$row['name']] && strcasecmp($row['type'], 'INTEGER') === 0 && preg_match('/WITHOUT\s+ROWID/i', $sql) !== 1;
                $options = $kind->isText() ? self::allowed($row['name'], [[$row['name'] => $sql]]) : [];
                [$default, $isExpression] = self::preset($row['dflt_value']);
                preg_match('/\((\d+)(?:\s*,\s*(\d+))?\)/', $row['type'], $size);

                $columns[$table][$row['name']] = new Column(
                    $row['name'],
                    $options === [] ? self::guess($kind, $row['name']) : Kind::Options,
                    $row['notnull'] === '0' && $row['pk'] === '0',
                    $default,
                    $isExpression || $isRowId || $row['hidden'] !== '0',
                    $kind->isText() && isset($size[1]) ? (int) $size[1] : null,
                    $kind === Kind::Decimal && isset($size[2]) ? (int) $size[2] : null,
                    $options,
                    stripos($row['type'], 'unsigned') !== false,
                    self::isAlone($row['name'], $unique),
                );
            }

            foreach ($this->rows("PRAGMA foreign_key_list({$quoted})") as $link) {
                $links[] = [
                    'tab' => $table,
                    'name' => $link['id'],
                    'col' => $link['from'],
                    'target' => $names[strtolower($link['table'])] ?? $link['table'],
                    'target_col' => $link['to'],
                ];
            }
        }

        foreach ($links as $index => $link) {
            if ($link['target_col'] === '') {
                $links[$index]['target_col'] = $keys[$link['target']][0] ?? '';
            }
        }

        return self::build($columns, $keys, $links);
    }

    /**
     * Get the kind of a column that SQLite stores as text or a number, because it has no types for dates and switches
     *
     * @param Kind $kind
     * @param string $name
     * @return Kind
     */
    private static function guess(Kind $kind, string $name): Kind
    {
        $name = Names::snake($name);

        return match (true) {
            $kind === Kind::Integer && preg_match('/^(is|has|can)_/', $name) === 1 => Kind::Boolean,
            $kind->isText() && str_ends_with($name, '_at') => Kind::Moment,
            $kind->isText() && preg_match('/(^|_)(date|birthday)$/', $name) === 1 => Kind::Date,
            default => $kind,
        };
    }

    /**
     * Put the columns, keys and references of every table together
     *
     * @param array<string, array<string, Column>> $columns
     * @param array<string, list<string>> $keys
     * @param list<array<string, string>> $links
     * @return array<string, Table>
     */
    private static function build(array $columns, array $keys, array $links): array
    {
        $grouped = $references = [];

        foreach ($links as $link) {
            $grouped[$link['tab']][$link['name']][] = $link;
        }

        foreach ($grouped as $table => $constraints) {
            foreach ($constraints as $parts) {
                if (count($parts) === 1) {
                    $references[$table][$parts[0]['col']] ??= new Reference($parts[0]['col'], $parts[0]['target'], $parts[0]['target_col']);
                }
            }
        }

        $tables = [];

        foreach ($columns as $name => $list) {
            $tables[$name] = new Table((string) $name, $list, $keys[$name] ?? [], $references[$name] ?? []);
        }

        return $tables;
    }

    /**
     * Get the fixed value that a default stands for, and whether it is worked out by the database instead
     *
     * @param string $default
     * @return array{0: string|null, 1: bool}
     */
    private static function preset(string $default): array
    {
        $text = trim($default);
        $text = preg_match('/^\((.*)\)$/s', $text, $inner) === 1 ? trim($inner[1]) : $text;

        return match (true) {
            $text === '', preg_match('/^null(::.*)?$/i', $text) === 1 => [null, false],
            preg_match('/^\'((?:[^\']|\'\')*)\'(::.*)?$/s', $text, $match) === 1 => [str_replace("''", "'", $match[1]), false],
            preg_match('/^"([^"]*)"$/', $text, $match) === 1 => [$match[1], false],
            preg_match('/^\(?(-?\d+(\.\d+)?)\)?(::.*)?$/', $text, $match) === 1 => [$match[1], false],
            preg_match('/^(true|false)$/i', $text) === 1 => [strtolower($text), false],
            default => [null, true],
        };
    }

    /**
     * Get the values that a check allows for a column
     *
     * @param string $column
     * @param array<int|string, array<string, string>> $rules
     * @return list<string>
     */
    private static function allowed(string $column, array $rules): array
    {
        $name = '["`\[(]*' . preg_quote($column, '/') . '["`\])]*';

        foreach ($rules as $rule) {
            if (count($rule) !== 1 || !isset($rule[$column])) {
                continue;
            }

            if (preg_match("/(?<![\\w])\\(?{$name}\\)?(?:::[\\w ]+)?\\)?\\s*(?:IN\\s*\\(|=\\s*ANY\\s*\\(+\\s*ARRAY\\[)((?:\\s*'(?:[^']|'')*'(?:::[\\w ]+)?\\s*,?)+)/i", $rule[$column], $match) === 1) {
                return self::quoted($match[1]);
            }
        }

        return [];
    }

    /**
     * Get the texts between quotes
     *
     * @param string $list
     * @return list<string>
     */
    private static function quoted(string $list): array
    {
        preg_match_all("/'((?:[^']|'')*)'/", $list, $matches);

        return array_map(static fn(string $text): string => str_replace("''", "'", $text), $matches[1]);
    }

    /**
     * Determine if one of the indexes allows every value of a column only once
     *
     * @param string $column
     * @param array<int|string, list<string>> $indexes
     * @return bool
     */
    private static function isAlone(string $column, array $indexes): bool
    {
        return in_array([$column], $indexes, true);
    }

    /**
     * Run a query and get every value as text
     *
     * @param string $sql
     * @return list<array<string, string>>
     */
    private function rows(string $sql): array
    {
        $statement = $this->pdo->query($sql);
        $rows = [];

        while ($statement !== false && is_array($row = $statement->fetch(PDO::FETCH_ASSOC))) {
            $rows[] = array_map(static fn(mixed $value): string => is_scalar($value) ? (string) $value : '', $row);
        }

        return $rows;
    }
}
