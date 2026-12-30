<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Operator;
use Doppar\Desk\Query\Value;
use Doppar\Desk\Support\Like;
use Phaseolies\Database\Entity\Builder;

class TextFilter extends Filter
{
    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'text';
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
        if ($condition->operator === Operator::Equal) {
            $query->whereIn($column, $this->texts($condition));

            return;
        }

        $query->whereNested(function (Builder $nested) use ($column, $condition): void {
            foreach ($condition->values() as $value) {
                $nested->orWhereLike($column, $this->pattern($nested, $value));
            }
        });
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
        if ($condition->operator === Operator::Equal) {
            $query->whereNotIn($column, $this->texts($condition));

            return;
        }

        foreach ($condition->values() as $value) {
            $query->where($column, Like::negation($query), $this->pattern($query, $value));
        }
    }

    /**
     * Get the text to look for, where a star at an end stands for any text
     *
     * @param Builder $query
     * @param Value $value
     * @return string
     */
    private function pattern(Builder $query, Value $value): string
    {
        $text = $value->text;
        $starts = !$value->quoted && strlen($text) > 1 && str_ends_with($text, '*');
        $ends = !$value->quoted && strlen($text) > 1 && str_starts_with($text, '*');
        $escaped = Like::escape($query, trim($text, $starts || $ends ? '*' : ''));

        return ($starts && !$ends ? '' : '%') . $escaped . ($ends && !$starts ? '' : '%');
    }

    /**
     * Get the values of a condition as text
     *
     * @param Condition $condition
     * @return list<string>
     */
    private function texts(Condition $condition): array
    {
        return array_map(static fn(Value $value): string => $value->text, $condition->values());
    }
}
