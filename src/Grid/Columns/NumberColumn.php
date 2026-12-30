<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Concerns\HasNumberFormat;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\NumberFilter;
use Doppar\Desk\Grid\Total;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

class NumberColumn extends Column
{
    use HasNumberFormat;

    protected string $align = 'end';

    /**
     * Show the sum of all rows under the column
     *
     * @return static
     */
    public function sum(): static
    {
        return $this->total(Total::Sum);
    }

    /**
     * Show the average of all rows under the column
     *
     * @return static
     */
    public function average(): static
    {
        return $this->total(Total::Average);
    }

    /**
     * Show the lowest value of all rows under the column
     *
     * @return static
     */
    public function lowest(): static
    {
        return $this->total(Total::Lowest);
    }

    /**
     * Show the highest value of all rows under the column
     *
     * @return static
     */
    public function highest(): static
    {
        return $this->total(Total::Highest);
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

        return '<span class="dk-number">' . Text::escape($this->written($value + 0)) . '</span>';
    }

    /**
     * Get the totals that fit the kind of column
     *
     * @return list<Total>
     */
    protected function fittingTotals(): array
    {
        $totals = [Total::Filled, Total::Missing, Total::Different];

        return $this->using === null ? [Total::Sum, Total::Average, Total::Lowest, Total::Highest, ...$totals] : $totals;
    }

    /**
     * Turn a value of the column that stands for all rows into HTML
     *
     * @param Total $total
     * @param mixed $value
     * @return string
     */
    protected function formatTotal(Total $total, mixed $value): string
    {
        if (!is_numeric($value)) {
            return parent::formatTotal($total, $value);
        }

        $isWhole = round($value + 0, 1) === round($value + 0);
        $decimals = $total === Total::Average && !$isWhole ? max(1, $this->decimals) : null;

        return '<span class="dk-number">' . Text::escape($this->written($value + 0, $decimals)) . '</span>';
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

    /**
     * Turn a value into text, a number or a date for a file
     *
     * @param mixed $value
     * @return mixed
     */
    protected function plain(mixed $value): mixed
    {
        return is_numeric($value) && strlen(preg_replace('/\D/', '', (string) $value) ?? '') <= 15 ? $value + 0 : parent::plain($value);
    }
}
