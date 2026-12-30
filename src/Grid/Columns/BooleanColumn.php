<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Filters\BooleanFilter;
use Doppar\Desk\Grid\Filters\Filter;

class BooleanColumn extends BadgeColumn
{
    /**
     * @var array<int|string, string>
     */
    protected array $options = [1 => 'Yes', 0 => 'No'];

    /**
     * @var array<int|string, string>
     */
    protected array $colors = [1 => 'success', 0 => 'neutral'];

    /**
     * @var array<int|string, string>
     */
    protected array $icons = [1 => 'success', 0 => 'danger'];

    /**
     * Set the text for on and off
     *
     * @param string $on
     * @param string $off
     * @return static
     */
    public function words(string $on, string $off): static
    {
        return $this->options([1 => $on, 0 => $off]);
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return BooleanFilter::make($this->name)->options($this->options)->colors($this->colors)->icons($this->icons);
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return mixed
     */
    public function parse(string $value): mixed
    {
        return (int) parent::parse($value);
    }
}
