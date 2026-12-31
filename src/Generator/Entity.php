<?php

namespace Doppar\Desk\Generator;

final class Entity
{
    /**
     * @param string $class
     * @param Table $table
     * @param bool $isNew
     * @param bool $isListed
     * @param list<Relation> $relations
     * @param list<string> $creatable
     * @param string|null $title
     * @param string|null $connection
     */
    public function __construct(
        public readonly string $class,
        public readonly Table $table,
        public readonly bool $isNew = true,
        public readonly bool $isListed = true,
        public readonly array $relations = [],
        public readonly array $creatable = [],
        public readonly ?string $title = null,
        public readonly ?string $connection = null,
    ) {}

    /**
     * Get the name of the class without its namespace
     *
     * @return string
     */
    public function name(): string
    {
        return class_basename($this->class);
    }

    /**
     * Get the relation that a column points along, such as "author" for "author_id"
     *
     * @param string $column
     * @return Relation|null
     */
    public function relationOf(string $column): ?Relation
    {
        return array_find($this->relations, static fn(Relation $relation): bool => $relation->type === 'bindTo' && $relation->localKey === $column);
    }

    /**
     * Determine if both times of a row are kept by the framework
     *
     * @return bool
     */
    public function hasTimes(): bool
    {
        return Columns::isMoment($this->table, 'created_at') && Columns::isMoment($this->table, 'updated_at');
    }

    /**
     * Determine if a deleted row stays in the table
     *
     * @return bool
     */
    public function keepsDeleted(): bool
    {
        return Columns::isMoment($this->table, 'deleted_at') && $this->table->columns['deleted_at']->isNullable;
    }
}
