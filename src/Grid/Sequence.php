<?php

namespace Doppar\Desk\Grid;

use Doppar\Desk\Support\Text;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class Sequence
{
    private const CHUNK = 500;

    private readonly Database $database;

    /**
     * @var \Closure(string): string
     */
    private readonly \Closure $quote;

    /**
     * @param Model $entity
     * @param string $column
     * @param list<string> $within
     * @param array{table: string, key: string, scope: array<string, mixed>}|null $between
     */
    public function __construct(
        private readonly Model $entity,
        private readonly string $column,
        private readonly array $within = [],
        private readonly ?array $between = null,
    ) {
        $this->database = new Database($entity->getConnectionName());
        $this->quote = $entity->newQuery()->quoteIdentifier(...);
    }

    /**
     * Get the column that holds the order
     *
     * @return string
     */
    public function column(): string
    {
        return $this->column;
    }

    /**
     * Determine if the order is kept in the table between two entities
     *
     * @return bool
     */
    public function isBetween(): bool
    {
        return $this->between !== null;
    }

    /**
     * Get the values that the rows share with this one when they are in the same group
     *
     * @param Model $record
     * @return array<string, mixed>
     */
    public function scopeOf(Model $record): array
    {
        return $this->between['scope'] ?? array_combine($this->within, array_map(static fn(string $name): mixed => $record->getAttributes()[$name] ?? null, $this->within));
    }

    /**
     * Get a short text that is the same for all rows of a group
     *
     * @param Model $record
     * @return string
     */
    public function groupOf(Model $record): string
    {
        return $this->between !== null || $this->within === [] ? '' : (string) json_encode(array_map(Text::plain(...), array_values($this->scopeOf($record))), JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Sort a query by the order, one group after the other
     *
     * @param Builder $query
     * @param string $direction
     * @return void
     */
    public function sort(Builder $query, string $direction = 'ASC'): void
    {
        if ($this->between === null) {
            foreach ($this->within as $name) {
                $query->orderBy($name);
            }

            $query->orderBy($this->column, $direction);

            return;
        }

        [$quote, $rows] = [$this->quote, ($this->quote)('desk_order')];
        $conditions = array_map(static fn(string $name): string => "{$rows}.{$quote($name)} = ?", array_keys($this->between['scope']));
        $conditions[] = "{$rows}.{$quote($this->between['key'])} = {$quote($this->entity->getTable())}.{$quote($this->entity->getKeyName())}";

        $query->orderByRaw(
            "(SELECT MIN({$rows}.{$quote($this->column)}) FROM {$quote($this->between['table'])} AS {$rows} WHERE " . implode(' AND ', $conditions) . ") {$direction}",
            array_values($this->between['scope'])
        );
    }

    /**
     * Move a row to the place of another row, and get the row whose place brings it back
     *
     * Moves in the same group wait for each other, and only the rows between the two places change.
     *
     * @param int|string $key
     * @param int|string $target
     * @param array<string, mixed> $scope
     * @param \Closure(int): mixed $save
     * @return string|null
     */
    public function move(int|string $key, int|string $target, array $scope, \Closure $save): ?string
    {
        $first = $this->read("SELECT MIN({$this->name('key')}) FROM {$this->table()} WHERE {$this->conditions($scope)}", $this->values($scope))[0][0] ?? null;

        if ($first === null || (string) $key === (string) $target) {
            return null;
        }

        return $this->database->transaction(function () use ($key, $target, $scope, $save, $first): ?string {
            $column = $this->name();
            $this->write("UPDATE {$this->table()} SET {$column} = {$column} WHERE {$this->conditions($scope)} AND {$this->name('key')} = ?", [...$this->values($scope), $first]);
            $places = $this->places($key, $target, $scope);

            if ($places === null) {
                return null;
            }

            if (!$this->isSound($places, $scope)) {
                $this->number($scope);
                $places = $this->places($key, $target, $scope) ?? $places;
            }

            [$from, $to] = [(int) $places[0], (int) $places[1]];
            $isUp = $from > $to;
            $this->write(
                "UPDATE {$this->table()} SET {$column} = {$column} " . ($isUp ? '+' : '-') . " 1 WHERE {$this->conditions($scope)} AND {$column} " . ($isUp ? '>= ? AND ' : '<= ? AND ') . $column . ($isUp ? ' < ?' : ' > ?'),
                [...$this->values($scope), $to, $from]
            );
            $save($to);
            $back = $this->read(
                "SELECT {$this->name('key')} FROM {$this->table()} WHERE {$this->conditions($scope)} AND {$column} " . ($isUp ? '<=' : '>=') . " ? AND {$this->name('key')} <> ? ORDER BY {$column} " . ($isUp ? 'DESC' : 'ASC') . ' LIMIT 1',
                [...$this->values($scope), $from, $key]
            );

            return (string) ($back[0][0] ?? $target);
        });
    }

    /**
     * Put a row at a place
     *
     * @param int|string $key
     * @param int $place
     * @param array<string, mixed> $scope
     * @return void
     */
    public function put(int|string $key, int $place, array $scope): void
    {
        $this->write("UPDATE {$this->table()} SET {$this->name()} = ? WHERE {$this->conditions($scope)} AND {$this->name('key')} = ?", [$place, ...$this->values($scope), $key]);
    }

    /**
     * Set the place of a row that is not saved yet
     *
     * @param Model $record
     * @param int $place
     * @return void
     */
    public function assign(Model $record, int $place): void
    {
        if (!$record->isCreatable($this->column)) {
            throw new \LogicException("Add \"{$this->column}\" to the creatable attributes of " . $record::class . ' to keep the order of its rows.');
        }

        $record->{$this->column} = $place;
    }

    /**
     * Put a row at the end when it is new or goes to another group
     *
     * @param Model $record
     * @param bool $isGiven
     * @return void
     */
    public function enter(Model $record, bool $isGiven = false): void
    {
        $before = $record->getOriginalAttributes();
        $scope = $this->scopeOf($record);
        $enters = $record->getKey() === null
            || array_any($scope, static fn(mixed $value, string $name): bool => array_key_exists($name, $before) && Text::plain($before[$name]) !== Text::plain($value));

        if ($enters && (!$isGiven || Text::plain($record->getAttributes()[$this->column] ?? null) === '')) {
            $this->assign($record, $this->next($scope));
        }
    }

    /**
     * Get the place after the last row of a group
     *
     * @param array<string, mixed> $scope
     * @return int
     */
    public function next(array $scope): int
    {
        return (int) ($this->read("SELECT MAX({$this->name()}) FROM {$this->table()} WHERE {$this->conditions($scope)}", $this->values($scope))[0][0] ?? 0) + 1;
    }

    /**
     * Get the keys of a group in order
     *
     * @param array<string, mixed> $scope
     * @return list<string>
     */
    public function keys(array $scope): array
    {
        return array_map(static fn(array $row): string => (string) $row[0], $this->ordered($scope));
    }

    /**
     * Get the places of two rows, when both are in the group
     *
     * @param int|string $key
     * @param int|string $target
     * @param array<string, mixed> $scope
     * @return array{0: mixed, 1: mixed}|null
     */
    private function places(int|string $key, int|string $target, array $scope): ?array
    {
        $rows = $this->read(
            "SELECT {$this->name('key')}, {$this->name()} FROM {$this->table()} WHERE {$this->conditions($scope)} AND {$this->name('key')} IN (?, ?)",
            [...$this->values($scope), $key, $target]
        );
        $places = array_column($rows, 1, 0);

        return array_key_exists($key, $places) && array_key_exists($target, $places) ? [$places[$key], $places[$target]] : null;
    }

    /**
     * Determine if every row between two places has a place of its own
     *
     * @param array{0: mixed, 1: mixed} $places
     * @param array<string, mixed> $scope
     * @return bool
     */
    private function isSound(array $places, array $scope): bool
    {
        if (in_array(null, $places, true)) {
            return false;
        }

        [$count, $different] = $this->read(
            "SELECT COUNT(*), COUNT(DISTINCT {$this->name()}) FROM {$this->table()} WHERE {$this->conditions($scope)} AND {$this->name()} BETWEEN ? AND ?",
            [...$this->values($scope), min($places), max($places)]
        )[0];

        return (int) $count === (int) $different;
    }

    /**
     * Number the rows of a group in the order they have now
     *
     * @param array<string, mixed> $scope
     * @return void
     */
    private function number(array $scope): void
    {
        $changed = [];

        foreach ($this->ordered($scope) as $index => [$key, $place]) {
            if ($place === null || (string) $place !== (string) ($index + 1)) {
                $changed[$key] = $index + 1;
            }
        }

        foreach (array_chunk($changed, self::CHUNK, true) as $some) {
            $keys = array_keys($some);
            $cases = implode(' ', array_map(static fn(int $place): string => "WHEN ? THEN {$place}", $some));
            $marks = implode(', ', array_fill(0, count($keys), '?'));
            $this->write(
                "UPDATE {$this->table()} SET {$this->name()} = CASE {$this->name('key')} {$cases} ELSE {$this->name()} END WHERE {$this->conditions($scope)} AND {$this->name('key')} IN ({$marks})",
                [...$keys, ...$this->values($scope), ...$keys]
            );
        }
    }

    /**
     * Get the keys and the places of a group in order
     *
     * @param array<string, mixed> $scope
     * @return list<array<int, mixed>>
     */
    private function ordered(array $scope): array
    {
        return $this->read(
            "SELECT {$this->name('key')}, {$this->name()} FROM {$this->table()} WHERE {$this->conditions($scope)} ORDER BY {$this->name()}, {$this->name('key')}",
            $this->values($scope)
        );
    }

    /**
     * Get the name of the column in SQL, or that of the key
     *
     * @param string $which
     * @return string
     */
    private function name(string $which = ''): string
    {
        return ($this->quote)($which === 'key' ? $this->between['key'] ?? $this->entity->getKeyName() : $this->column);
    }

    /**
     * Get the name of the table in SQL
     *
     * @return string
     */
    private function table(): string
    {
        return ($this->quote)($this->between['table'] ?? $this->entity->getTable());
    }

    /**
     * Write the conditions of a group in SQL
     *
     * @param array<string, mixed> $scope
     * @return string
     */
    private function conditions(array $scope): string
    {
        $conditions = [];

        foreach ($scope as $name => $value) {
            $conditions[] = ($this->quote)($name) . ($value === null ? ' IS NULL' : ' = ?');
        }

        return $conditions === [] ? '1 = 1' : implode(' AND ', $conditions);
    }

    /**
     * Get the values for the conditions of a group
     *
     * @param array<string, mixed> $scope
     * @return list<string>
     */
    private function values(array $scope): array
    {
        return array_values(array_map(Text::plain(...), array_filter($scope, static fn(mixed $value): bool => $value !== null)));
    }

    /**
     * Read rows as lists
     *
     * @param string $sql
     * @param list<mixed> $values
     * @return list<array<int, mixed>>
     */
    private function read(string $sql, array $values): array
    {
        return array_values($this->database->statement($sql, $values)->fetchAll(\PDO::FETCH_NUM));
    }

    /**
     * Change rows
     *
     * @param string $sql
     * @param list<mixed> $values
     * @return void
     */
    private function write(string $sql, array $values): void
    {
        $this->database->execute($sql, $values);
    }
}
