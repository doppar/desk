<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Query\Unordered;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final readonly class Measure
{
    private const VALUE = 'desk_value';

    private const WEIGHT = 'desk_weight';

    /**
     * @param string $function
     * @param string $column
     */
    private function __construct(
        private string $function,
        private string $column = '',
    ) {}

    /**
     * Count the rows
     *
     * @return self
     */
    public static function count(): self
    {
        return new self('COUNT');
    }

    /**
     * Add up a column
     *
     * @param string $column
     * @return self
     */
    public static function sum(string $column): self
    {
        return new self('SUM', $column);
    }

    /**
     * Take the average of a column
     *
     * @param string $column
     * @return self
     */
    public static function average(string $column): self
    {
        return new self('AVG', $column);
    }

    /**
     * Take the lowest value of a column
     *
     * @param string $column
     * @return self
     */
    public static function lowest(string $column): self
    {
        return new self('MIN', $column);
    }

    /**
     * Take the highest value of a column
     *
     * @param string $column
     * @return self
     */
    public static function highest(string $column): self
    {
        return new self('MAX', $column);
    }

    /**
     * Determine if the measure counts rows
     *
     * @return bool
     */
    public function isCount(): bool
    {
        return $this->function === 'COUNT';
    }

    /**
     * Determine if the parts add up to the whole
     *
     * @return bool
     */
    public function isAdditive(): bool
    {
        return in_array($this->function, ['COUNT', 'SUM'], true);
    }

    /**
     * Measure all rows of a query at once
     *
     * @param Builder $query
     * @return float|null
     */
    public function total(Builder $query): ?float
    {
        return $this->combine($this->read($query, []));
    }

    /**
     * Measure the rows of each group of a query
     *
     * @param Builder $query
     * @param array<string, string> $groups
     * @param int|null $limit
     * @return list<array<string, mixed>>
     */
    public function read(Builder $query, array $groups, ?int $limit = null): array
    {
        $query = Unordered::copy($query->withoutEagerLoad());

        foreach ($groups as $alias => $expression) {
            $query->selectRaw("{$expression} as {$query->quoteIdentifier($alias)}")->groupByRaw($expression);
        }

        $column = $this->isCount() ? '*' : $query->quoteIdentifier($this->column);
        $isAverage = $this->function === 'AVG';
        $function = $isAverage ? 'SUM' : $this->function;
        $query->selectRaw("{$function}({$column}) as " . self::VALUE);

        if ($isAverage) {
            $query->selectRaw("COUNT({$column}) as " . self::WEIGHT);
        }

        if ($limit !== null) {
            $query->orderByRaw(implode(', ', ["COALESCE({$this->function}({$column}), 0) DESC", ...array_values($groups)]))->limit($limit);
        }

        return array_map(
            static fn(mixed $row): array => $row instanceof Model ? $row->getAttributes() : (array) $row,
            array_values($query->get()->all())
        );
    }

    /**
     * Combine the parts that belong together into one number
     *
     * @param list<array<string, mixed>> $rows
     * @return float|null
     */
    public function combine(array $rows): ?float
    {
        $rows = array_filter($rows, static fn(array $row): bool => $row[self::VALUE] !== null);
        $values = array_map(static fn(array $row): float => (float) $row[self::VALUE], array_values($rows));

        if ($values === []) {
            return $this->isAdditive() ? 0.0 : null;
        }

        return match ($this->function) {
            'MIN' => min($values),
            'MAX' => max($values),
            'AVG' => array_sum($values) / max(1, array_sum(array_column($rows, self::WEIGHT))),
            default => (float) array_sum($values),
        };
    }
}
