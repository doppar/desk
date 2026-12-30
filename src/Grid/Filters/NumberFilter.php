<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Operator;
use Doppar\Desk\Query\Value;
use Phaseolies\Database\Entity\Builder;

class NumberFilter extends Filter
{
    protected string $prefix = '';

    /**
     * Show a sign such as "$" before the numbers
     *
     * @param string $prefix
     * @return static
     */
    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'number';
    }

    /**
     * Get what is wrong with a condition
     *
     * @param Condition $condition
     * @return string|null
     */
    public function problem(Condition $condition): ?string
    {
        if ($this->isPresence($condition)) {
            return null;
        }

        foreach ($condition->values() as $value) {
            if (!is_numeric($value->text)) {
                return "\"{$this->name}\" needs a number, not \"{$value->text}\".";
            }
        }

        return null;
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
        $numbers = $this->numbers($condition);

        if ($condition->operator === Operator::Between) {
            $this->isOpen($numbers[0]) || $query->where($column, '>=', $numbers[0]);
            $this->isOpen($numbers[1]) || $query->where($column, '<=', $numbers[1]);

            return;
        }

        $condition->operator->isComparison()
            ? $query->where($column, $condition->operator->value, $numbers[0])
            : $query->whereIn($column, $numbers);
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
        $numbers = $this->numbers($condition);

        if ($condition->operator === Operator::Between) {
            $this->isOpen($numbers[0]) || $query->orWhere($column, '<', $numbers[0]);
            $this->isOpen($numbers[1]) || $query->orWhere($column, '>', $numbers[1]);

            return;
        }

        match ($condition->operator) {
            Operator::Above => $query->where($column, '<=', $numbers[0]),
            Operator::AtLeast => $query->where($column, '<', $numbers[0]),
            Operator::Below => $query->where($column, '>=', $numbers[0]),
            Operator::AtMost => $query->where($column, '>', $numbers[0]),
            default => $query->whereNotIn($column, $numbers),
        };
    }

    /**
     * Describe the filter for the browser
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [...parent::toArray(), 'prefix' => $this->prefix];
    }

    /**
     * Get the values as numbers, with null for the open end of a range
     *
     * @param Condition $condition
     * @return list<int|float|null>
     */
    private function numbers(Condition $condition): array
    {
        return array_map(static fn(?Value $value): int|float|null => match (true) {
            $value === null => null,
            filter_var($value->text, FILTER_VALIDATE_INT) !== false => (int) $value->text,
            default => (float) $value->text,
        }, $condition->values);
    }

    /**
     * Determine if this end of a range is open
     *
     * @param int|float|null $number
     * @return bool
     */
    private function isOpen(int|float|null $number): bool
    {
        return $number === null;
    }
}
