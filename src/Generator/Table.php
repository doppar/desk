<?php

namespace Doppar\Desk\Generator;

final class Table
{
    /**
     * @param string $name
     * @param array<string, Column> $columns
     * @param list<string> $keys
     * @param array<string, Reference> $references
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
        public readonly array $keys = [],
        public readonly array $references = [],
    ) {}

    /**
     * Get the column that identifies a row, or null when there is none or more than one
     *
     * @return Column|null
     */
    public function key(): ?Column
    {
        return count($this->keys) === 1 ? $this->columns[$this->keys[0]] ?? null : null;
    }

    /**
     * Determine if the table only connects two others, such as "post_tag"
     *
     * @return bool
     */
    public function isPivot(): bool
    {
        if (count($this->references) !== 2) {
            return false;
        }

        $others = array_diff_key($this->columns, $this->references);
        $key = $this->key();

        if ($key !== null && $key->isFilled) {
            unset($others[$key->name]);
        }

        $own = array_diff_key($others, ['created_at' => true, 'updated_at' => true]);

        return ($key === null || $own === []) && array_all($others, static fn(Column $column): bool => $column->isOptional());
    }

    /**
     * Get the same table with these references
     *
     * @param array<string, Reference> $references
     * @return self
     */
    public function referring(array $references): self
    {
        return new self($this->name, $this->columns, $this->keys, $references);
    }
}
