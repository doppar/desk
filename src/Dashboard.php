<?php

namespace Doppar\Desk;

use Doppar\Desk\Widgets\Widget;

abstract class Dashboard
{
    protected string $period = 'last-30-days';

    protected bool $welcome = true;

    /**
     * List the widgets, in the order they show
     *
     * @return list<Widget>
     */
    abstract public function widgets(): array;

    /**
     * List the periods to pick from, such as "last-7-days", "this-month" or "2026"
     *
     * @return list<string>
     */
    public function periods(): array
    {
        return ['last-7-days', 'last-30-days', 'last-90-days', 'this-month', 'this-year'];
    }

    /**
     * Get the period that shows first
     *
     * @return string
     */
    public function period(): string
    {
        return $this->period;
    }

    /**
     * Determine if the cards about the account and the panel show above the widgets
     *
     * @return bool
     */
    public function hasWelcome(): bool
    {
        return $this->welcome;
    }
}
