<?php

namespace Doppar\Desk\Grid\Concerns;

use Doppar\Desk\Support\Words;

trait HasNumberFormat
{
    protected int $decimals = 0;

    protected string $prefix = '';

    protected string $suffix = '';

    /**
     * Show this many decimals
     *
     * @param int $decimals
     * @return static
     */
    public function decimals(int $decimals): static
    {
        $this->decimals = $decimals;

        return $this;
    }

    /**
     * Show the number as money
     *
     * @param string $symbol
     * @param int $decimals
     * @return static
     */
    public function money(string $symbol = '$', int $decimals = 2): static
    {
        return $this->prefix($symbol)->decimals($decimals);
    }

    /**
     * Show text before the number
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
     * Show text after the number
     *
     * @param string $suffix
     * @return static
     */
    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * Write a number the way people see it
     *
     * @param int|float $value
     * @param int|null $decimals
     * @return string
     */
    protected function written(int|float $value, ?int $decimals = null): string
    {
        return ($value < 0 ? '−' : '') . $this->prefix . Words::number(abs($value), $decimals ?? $this->decimals) . $this->suffix;
    }
}
