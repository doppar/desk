<?php

namespace Doppar\Desk\Grid\Filters;

class BooleanFilter extends SelectFilter
{
    /**
     * @var array<int|string, string>
     */
    protected array $options = [1 => 'Yes', 0 => 'No'];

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
}
