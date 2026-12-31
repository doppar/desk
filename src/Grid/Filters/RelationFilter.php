<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Value;
use Phaseolies\Database\Entity\Builder;

class RelationFilter extends Filter
{
    private const LIMIT = 30;

    /**
     * Set the relation and the column that names its rows, such as "category.name"
     *
     * @param string $column
     * @return static
     */
    public function column(string $column): static
    {
        return parent::column(str_contains($column, '.') ? $column : "{$column}.name");
    }

    /**
     * Set the column that names the related rows
     *
     * @param string $column
     * @return static
     */
    public function title(string $column): static
    {
        $this->column = $column;

        return $this;
    }

    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'relation';
    }

    /**
     * Keep the rows whose column meets the condition
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    protected function match(Builder $query, string $column, Condition $condition): void
    {
        $query->whereIn($column, array_map(static fn(Value $value): string => $value->text, $condition->values()));
    }

    /**
     * Keep the rows whose column has a value that does not meet the condition
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    protected function mismatch(Builder $query, string $column, Condition $condition): void
    {
        $query->whereNotIn($column, array_map(static fn(Value $value): string => $value->text, $condition->values()));
    }

    /**
     * Get the options to pick from, with the number of rows of each
     *
     * @param Builder $rows
     * @param string $search
     * @param bool $counted
     * @return list<array{value: string, label: string, count: int|null, color: string|null, icon: string|null}>
     */
    public function choices(Builder $rows, string $search = '', bool $counted = true): array
    {
        if ($this->relation === null || $this->using !== null) {
            return [];
        }

        $facet = Facet::ofRelation($rows, $this->relation, $this->column);

        if ($facet === null) {
            return [];
        }

        return array_map(static fn(array $choice): array => [
            'value' => $choice['label'],
            'label' => $choice['label'],
            'count' => $choice['count'],
            'color' => null,
            'icon' => null,
        ], $facet->choices($search, self::LIMIT, $counted));
    }

    /**
     * Get the names of related rows that fit a name somebody asked for, or null when there is nothing to look up
     *
     * @param Builder $rows
     * @param string $name
     * @return list<string>|null
     */
    public function names(Builder $rows, string $name): ?array
    {
        $facet = $this->relation === null || $this->using !== null ? null : Facet::ofRelation($rows, $this->relation, $this->column);

        if ($facet === null) {
            return null;
        }

        $names = array_column($facet->choices($name, self::LIMIT, false), 'label');
        $same = array_values(array_filter($names, static fn(string $found): bool => mb_strtolower($found) === mb_strtolower($name)));

        return $same === [] ? $names : $same;
    }
}
