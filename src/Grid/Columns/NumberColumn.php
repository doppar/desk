<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\NumberFilter;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

class NumberColumn extends Column
{
    protected string $align = 'end';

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
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return NumberFilter::make($this->name)->prefix($this->prefix);
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return 'hash';
    }

    /**
     * Turn a value into HTML
     *
     * @param mixed $value
     * @param Model $record
     * @return string
     */
    protected function format(mixed $value, Model $record): string
    {
        if (!is_numeric($value)) {
            return Text::escape(Text::plain($value));
        }

        $sign = $value < 0 ? '−' : '';
        $number = $sign . $this->prefix . number_format(abs($value + 0), $this->decimals) . $this->suffix;

        return '<span class="dk-number">' . Text::escape($number) . '</span>';
    }

    /**
     * Describe how the value is changed in the browser
     *
     * @param Model $record
     * @return array<string, mixed>
     */
    public function editor(Model $record): array
    {
        return ['type' => 'number', 'value' => Text::plain($record->{$this->name})];
    }
}
