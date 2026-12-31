<?php

namespace Doppar\Desk\Grid\Filters;

use DateTimeImmutable;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Operator;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

class DateFilter extends Filter
{
    protected string $format = 'Y-m-d H:i:s';

    /**
     * Set the filter up for a column that stores dates without a time
     *
     * @return static
     */
    public function withoutTime(): static
    {
        $this->format = 'Y-m-d';

        return $this;
    }

    /**
     * Get the format in which the column stores its dates
     *
     * @return string
     */
    public function getFormat(): string
    {
        return $this->format;
    }

    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'date';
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
            if (Period::parse($value->text) === null) {
                return Words::of('":filter" needs a date such as 2026-12-30, today or last-30-days, not ":text".', ['filter' => $this->name, 'text' => $value->text]);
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
        foreach ($this->ranges($condition) as [$from, $until]) {
            $query->whereNested(function (Builder $nested) use ($column, $from, $until): void {
                $from === null || $nested->where($column, '>=', $from->format($this->format));
                $until === null || $nested->where($column, '<', $until->format($this->format));
            }, 'OR');
        }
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
        foreach ($this->ranges($condition) as [$from, $until]) {
            $query->whereNested(function (Builder $nested) use ($column, $from, $until): void {
                $from === null || $nested->orWhere($column, '<', $from->format($this->format));
                $until === null || $nested->orWhere($column, '>=', $until->format($this->format));
            });
        }
    }

    /**
     * Describe the filter for the browser
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [...parent::toArray(), 'periods' => Period::EXAMPLES, 'names' => array_combine(Period::EXAMPLES, array_map(Period::label(...), Period::EXAMPLES))];
    }

    /**
     * Get the ranges a condition asks for, each from a moment until another one
     *
     * @param Condition $condition
     * @return list<array{0: DateTimeImmutable|null, 1: DateTimeImmutable|null}>
     */
    private function ranges(Condition $condition): array
    {
        $periods = array_map(static fn($value) => $value === null ? null : Period::parse($value->text), $condition->values);
        $first = $periods[0] ?? null;

        return match ($condition->operator) {
            Operator::Between => [[$first?->start, ($periods[1] ?? null)?->end]],
            Operator::Above => [[$first?->end, null]],
            Operator::AtLeast => [[$first?->start, null]],
            Operator::Below => [[null, $first?->start]],
            Operator::AtMost => [[null, $first?->end]],
            default => array_map(static fn(?Period $period): array => [$period?->start, $period?->end], $periods),
        };
    }
}
