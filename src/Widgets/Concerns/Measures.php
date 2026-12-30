<?php

namespace Doppar\Desk\Widgets\Concerns;

use Closure;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Widgets\Measure;

trait Measures
{
    protected ?Measure $measure = null;

    protected ?Closure $using = null;

    /**
     * Count the rows, which happens when nothing else is asked for
     *
     * @return static
     */
    public function count(): static
    {
        $this->measure = Measure::count();

        return $this;
    }

    /**
     * Add up a column
     *
     * @param string $column
     * @return static
     */
    public function sum(string $column): static
    {
        $this->measure = Measure::sum($column);

        return $this;
    }

    /**
     * Take the average of a column
     *
     * @param string $column
     * @return static
     */
    public function average(string $column): static
    {
        $this->measure = Measure::average($column);

        return $this;
    }

    /**
     * Take the lowest value of a column
     *
     * @param string $column
     * @return static
     */
    public function lowest(string $column): static
    {
        $this->measure = Measure::lowest($column);

        return $this;
    }

    /**
     * Take the highest value of a column
     *
     * @param string $column
     * @return static
     */
    public function highest(string $column): static
    {
        $this->measure = Measure::highest($column);

        return $this;
    }

    /**
     * Get the numbers from a callback, which follows the period when it asks for one
     *
     * @param Closure(Period): mixed $using
     * @return static
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * Determine if the widget follows the period of the dashboard
     *
     * @return bool
     */
    public function isDated(): bool
    {
        return $this->using === null ? $this->dated !== null : $this->wantsPeriod($this->using);
    }

    /**
     * Get what is measured
     *
     * @return Measure
     */
    protected function measure(): Measure
    {
        return $this->measure ??= Measure::count();
    }

    /**
     * Get the numbers of the callback
     *
     * @param Period|null $period
     * @return mixed
     */
    protected function ask(?Period $period): mixed
    {
        return $this->using === null ? null : ($this->isDated() ? ($this->using)($period) : ($this->using)());
    }
}
