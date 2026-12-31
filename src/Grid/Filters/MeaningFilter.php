<?php

namespace Doppar\Desk\Grid\Filters;

use Closure;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Support\Facades\Log;

class MeaningFilter extends Filter
{
    protected ?Closure $finding = null;

    /**
     * Set how the closest rows are found
     *
     * @param Closure(string): list<int|string> $finding
     * @return static
     */
    public function finding(Closure $finding): static
    {
        $this->finding = $finding;

        return $this;
    }

    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'meaning';
    }

    /**
     * Get what is wrong with a condition
     *
     * @param Condition $condition
     * @return string|null
     */
    public function problem(Condition $condition): ?string
    {
        $problem = parent::problem($condition);

        if ($problem !== null) {
            return $problem;
        }

        try {
            $this->closest($condition);
        } catch (\Throwable $exception) {
            Log::error('Nothing found by meaning: ' . $exception->getMessage());

            return Words::of('Searching by meaning does not work right now. Search for a word.');
        }

        return null;
    }

    /**
     * Get the keys of the rows that are about what somebody typed, the closest first
     *
     * @param Condition $condition
     * @return list<int|string>
     */
    public function closest(Condition $condition): array
    {
        $keys = [];

        foreach ($condition->values() as $value) {
            array_push($keys, ...($this->finding === null ? [] : ($this->finding)($value->text)));
        }

        return array_values(array_unique($keys));
    }

    /**
     * Keep the rows that are about it
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    protected function match(Builder $query, string $column, Condition $condition): void
    {
        $query->whereIn($column, $this->closest($condition));
    }

    /**
     * Keep the rows that are not about it
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    protected function mismatch(Builder $query, string $column, Condition $condition): void
    {
        $query->whereNotIn($column, $this->closest($condition));
    }

    /**
     * Treat every word as something to look for
     *
     * @param Condition $condition
     * @return bool
     */
    protected function isPresence(Condition $condition): bool
    {
        return false;
    }
}
