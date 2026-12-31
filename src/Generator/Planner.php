<?php

namespace Doppar\Desk\Generator;

use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;
use Phaseolies\Database\Entity\Relations\BindToMany;
use Phaseolies\Database\Entity\Relations\LinkMany;

final class Planner
{
    private const PRIVATE = '/^(migrations?|sessions?|cache|cache_locks|jobs|job_batches|failed_jobs|password_resets?|password_reset_tokens|personal_access_tokens?|notifications|notification_deliveries|spatial_ref_sys|desk_.+|cynosure_.+|queue_.+|telescope_.+|.+_history)$/';

    /**
     * @param array<string, Table> $tables
     * @param array<string, class-string<Model>> $existing
     * @param string $driver
     * @param string|null $connection
     * @param string $namespace
     * @param list<string> $taken
     */
    public function __construct(
        private readonly array $tables,
        private readonly array $existing = [],
        private readonly string $driver = 'sqlite',
        private readonly ?string $connection = null,
        private readonly string $namespace = 'App\\Models',
        private readonly array $taken = [],
    ) {}

    /**
     * Determine if a table belongs to the framework or a package, so that it is only used when somebody asks for it
     *
     * @param string $table
     * @return bool
     */
    public static function isPrivate(string $table): bool
    {
        return preg_match(self::PRIVATE, $table) === 1;
    }

    /**
     * Get why a table cannot have a resource, or null when it can
     *
     * @param string $name
     * @return string|null
     */
    public function problem(string $name): ?string
    {
        $table = $this->tables[$name] ?? null;

        return match (true) {
            $table === null => 'there is no such table',
            preg_match('/^[A-Za-z_]\w*$/', $name) !== 1 => 'its name has other signs than letters, numbers and _',
            $this->driver !== 'sqlite' && $name !== strtolower($name) => 'its name has capital letters',
            $table->isPivot() => 'it only connects two other tables',
            $table->keys === [] => 'it has no primary key',
            $table->key() === null => 'its primary key has more than one column',
            !$this->isUsable($table->keys[0]) => 'the name of its primary key cannot be used',
            default => null,
        };
    }

    /**
     * Work out the entity of every chosen table, together with the entities that they point at
     *
     * @param list<string> $chosen
     * @return list<Entity>
     */
    public function plan(array $chosen): array
    {
        $classes = $this->existing;
        $names = $chosen;
        $used = array_map(strtolower(...), [...$this->taken, ...array_values($classes)]);

        foreach ($chosen as $name) {
            foreach ($this->tables[$name]->references as $reference) {
                if (!isset($classes[$reference->table]) && !in_array($reference->table, $names, true) && $this->problem($reference->table) === null) {
                    $names[] = $reference->table;
                }
            }
        }

        foreach ($names as $name) {
            if (!isset($classes[$name])) {
                $classes[$name] = $this->className($name, $used);
                $used[] = strtolower($classes[$name]);
            }
        }

        $entities = [];

        foreach ($names as $name) {
            $isListed = in_array($name, $chosen, true);
            $entities[] = isset($this->existing[$name])
                ? $this->existing(new $this->existing[$name](), $isListed)
                : $this->create($name, $classes, $isListed);
        }

        return $entities;
    }

    /**
     * Describe an entity that is there already, with the relations that its class has
     *
     * @param Model $model
     * @param bool $isListed
     * @return Entity
     */
    public function existing(Model $model, bool $isListed = true): Entity
    {
        $table = $this->tableOf($model->getTable()) ?? new Table($model->getTable(), []);
        $columns = array_filter($table->columns, fn(Column $column): bool => $this->isUsable($column->name));

        return new Entity(
            $model::class,
            new Table($table->name, $columns, [$model->getKeyName()], $table->references),
            false,
            $isListed,
            $this->relationsOf($model, $table),
            array_values(array_filter(array_keys($columns), $model->isCreatable(...))),
            Columns::title($table),
            $model->getConnectionName(),
        );
    }

    /**
     * Describe the entity of a table that has none
     *
     * @param string $name
     * @param array<string, string> $classes
     * @param bool $isListed
     * @return Entity
     */
    private function create(string $name, array $classes, bool $isListed): Entity
    {
        $table = $this->tables[$name];
        $table = new Table($name, array_filter($table->columns, fn(Column $column): bool => $this->isUsable($column->name)), $table->keys, $table->references);
        $entity = new Entity($classes[$name], $table, true, $isListed, $this->relations($table, $classes), [], Columns::title($table), $this->connection);
        $creatable = array_filter($table->columns, static fn(Column $column): bool => !Columns::isAutomatic($column)
            && !($entity->hasTimes() && in_array($column->name, ['created_at', 'updated_at'], true))
            && !($entity->keepsDeleted() && $column->name === 'deleted_at'));

        return new Entity($entity->class, $table, true, $isListed, $entity->relations, array_map(strval(...), array_keys($creatable)), $entity->title, $entity->connection);
    }

    /**
     * Get the relations of a new entity in both directions
     *
     * @param Table $table
     * @param array<string, string> $classes
     * @return list<Relation>
     */
    private function relations(Table $table, array $classes): array
    {
        $used = array_map(strtolower(...), array_keys($table->columns));
        $relations = [];

        foreach ($table->references as $reference) {
            if (isset($classes[$reference->table], $table->columns[$reference->column]) && $this->isUsable($reference->key)) {
                $word = Names::singular(Names::snake($reference->table));
                $name = $this->relationName([self::wordOf($reference->column), $word, "{$word}_row"], $used);
                $relations[] = new Relation($name, 'bindTo', $classes[$reference->table], $reference->table, $reference->key, $reference->column, null, Columns::title($this->tables[$reference->table]));
            }
        }

        foreach ($this->tables as $other) {
            $links = array_filter($other->references, fn(Reference $reference): bool => $reference->table === $table->name && $this->isUsable($reference->column) && $this->isUsable($reference->key));

            if ($links === []) {
                continue;
            }

            if ($other->isPivot()) {
                array_push($relations, ...$this->pivots($table, $other, $links, $classes, $used));

                continue;
            }

            foreach (isset($classes[$other->name]) ? $links : [] as $link) {
                $isOne = $other->columns[$link->column]->isUnique || $other->keys === [$link->column];
                $word = Names::snake($other->name);
                $word = $isOne ? Names::singular($word) : Names::plural($word);
                $base = self::wordOf($link->column);
                $isMain = $base === Names::singular(Names::snake($table->name)) || (count($links) === 1 && $other->name !== $table->name);
                $name = $this->relationName([
                    ...($other->name === $table->name && $base === 'parent' ? ['children'] : []),
                    ...($isMain ? [$word] : []),
                    "{$base}_{$word}",
                    "{$word}_by_{$base}",
                ], $used);
                $relations[] = new Relation($name, $isOne ? 'linkOne' : 'linkMany', $classes[$other->name], $other->name, $link->column, $link->key, null, Columns::title($other));
            }
        }

        return $relations;
    }

    /**
     * Get the relations that go through a table which connects two others
     *
     * @param Table $table
     * @param Table $pivot
     * @param array<string, Reference> $links
     * @param array<string, string> $classes
     * @param list<string> $used
     * @return list<Relation>
     */
    private function pivots(Table $table, Table $pivot, array $links, array $classes, array &$used): array
    {
        $relations = [];

        if ($this->driver !== 'sqlite' && $pivot->name !== strtolower($pivot->name)) {
            return [];
        }

        foreach ($links as $link) {
            $other = array_find($pivot->references, static fn(Reference $reference): bool => $reference->column !== $link->column);

            if ($other === null || !isset($classes[$other->table]) || [$link->key] !== $table->keys || [$other->key] !== $this->tables[$other->table]->keys || !$this->isUsable($other->column)) {
                continue;
            }

            $word = Names::plural(self::wordOf($other->column));
            $name = $this->relationName([$word, Names::plural(Names::snake($other->table)), Names::snake($pivot->name)], $used);
            $relations[] = new Relation($name, 'bindToMany', $classes[$other->table], $other->table, $link->column, $other->column, $pivot->name, Columns::title($this->tables[$other->table]));
        }

        return $relations;
    }

    /**
     * Get the relations that the class of an entity has
     *
     * @param Model $model
     * @param Table $table
     * @return list<Relation>
     */
    private function relationsOf(Model $model, Table $table): array
    {
        $names = array_map(static fn(string $column): string => Names::method(self::wordOf($column)), array_filter(array_map(strval(...), array_keys($table->columns)), static fn(string $column): bool => str_ends_with(Names::snake($column), '_id')));

        foreach ((new \ReflectionClass($model))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();

            if ($type instanceof \ReflectionNamedType && in_array($type->getName(), [BindTo::class, BindToMany::class, LinkMany::class], true)) {
                $names[] = $method->getName();
            }
        }

        $relations = [];

        foreach (array_unique($names) as $name) {
            $relation = $this->relationIn($model, $name);

            if ($relation !== null) {
                $relations[] = $relation;
            }
        }

        return $relations;
    }

    /**
     * Read a relation from the class of an entity
     *
     * @param Model $model
     * @param string $name
     * @return Relation|null
     */
    private function relationIn(Model $model, string $name): ?Relation
    {
        if (!method_exists($model, $name) || method_exists(Model::class, $name)) {
            return null;
        }

        $method = new \ReflectionMethod($model, $name);

        $returns = $method->getReturnType();
        $isOther = $returns !== null && (!$returns instanceof \ReflectionNamedType || !is_a($returns->getName(), Builder::class, true));

        if ($isOther || !$method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
            return null;
        }

        $defined = $model->{$name}();
        $type = match (true) {
            $defined instanceof BindTo => 'bindTo',
            $defined instanceof BindToMany => 'bindToMany',
            $defined instanceof LinkMany => 'linkMany',
            default => null,
        };
        $class = $type === null ? '' : $model->getLastRelatedModel();

        if ($type === null || !is_subclass_of($class, Model::class)) {
            return null;
        }

        $related = new $class();
        $isHere = $related->getConnectionName() === $model->getConnectionName();
        $table = $isHere ? $this->tableOf($related->getTable()) : null;

        return new Relation(
            $name,
            $type,
            $class,
            $related->getTable(),
            $model->getLastForeignKey(),
            (string) ($type === 'bindToMany' ? $model->getLastRelatedKey() : $model->getLastLocalKey()),
            $type === 'bindToMany' ? (string) $model->getLastPivotTable() : null,
            $table === null ? null : Columns::title($table),
        );
    }

    /**
     * Find a table by the name that an entity gives it, which is in small letters
     *
     * @param string $name
     * @return Table|null
     */
    private function tableOf(string $name): ?Table
    {
        return $this->tables[$name] ?? array_find($this->tables, static fn(Table $table): bool => strtolower($table->name) === $name);
    }

    /**
     * Get the first name that is still free
     *
     * @param list<string> $words
     * @param list<string> $used
     * @return string
     */
    private function relationName(array $words, array &$used): string
    {
        $names = array_map(Names::method(...), $words);
        $isFree = static fn(string $name): bool => preg_match('/^[a-z]\w*$/i', $name) === 1 && !in_array(strtolower($name), $used, true) && !method_exists(Model::class, $name) && !property_exists(Model::class, $name);
        $name = array_find($names, $isFree) ?? '';

        for ($number = 2; $name === ''; $number++) {
            $name = $isFree(end($names) . $number) ? end($names) . $number : '';
        }

        $used[] = strtolower($name);

        return $name;
    }

    /**
     * Get a class for a table that no other table has
     *
     * @param string $table
     * @param list<string> $used
     * @return string
     */
    private function className(string $table, array $used): string
    {
        $name = Names::entity($table);
        $names = [$name, ucfirst(Names::method($table)), "{$name}Entry"];

        for ($number = 2; ; $number++) {
            foreach ($names as $class) {
                if (!in_array(strtolower("{$this->namespace}\\{$class}"), $used, true)) {
                    return "{$this->namespace}\\{$class}";
                }
            }

            $names = ["{$name}{$number}"];
        }
    }

    /**
     * Determine if the framework can read and write a column with this name
     *
     * @param string $column
     * @return bool
     */
    private function isUsable(string $column): bool
    {
        return preg_match('/^[A-Za-z_]\w*$/', $column) === 1 && ($this->driver !== 'pgsql' || $column === strtolower($column));
    }

    /**
     * Get the word in the name of a column that points at another table
     *
     * @param string $column
     * @return string
     */
    private static function wordOf(string $column): string
    {
        return (string) preg_replace('/(?<=.)_(id|uuid|key|code|no)$/', '', Names::snake($column));
    }
}
