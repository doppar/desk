<?php

namespace Doppar\Desk\Grid\Concerns;

use Closure;
use Doppar\Desk\Grid\Total;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

trait HasTotals
{
    protected ?Total $total = null;

    protected ?Closure $summary = null;

    protected string $summaryLabel = '';

    /**
     * Show a total of all rows under the column
     *
     * @param Total $total
     * @return static
     */
    public function total(Total $total): static
    {
        $this->total = $total;

        return $this;
    }

    /**
     * Show the result of a callback under the column, which gets the rows that meet the filter
     *
     * @param string $label
     * @param Closure(Builder): mixed $summary
     * @return static
     */
    public function summary(string $label, Closure $summary): static
    {
        $this->summaryLabel = $label;
        $this->summary = $summary;

        return $this->total(Total::Own);
    }

    /**
     * Get the total that shows at first
     *
     * @return Total|null
     */
    public function getTotal(): ?Total
    {
        return $this->total;
    }

    /**
     * Get the callback of a total of its own
     *
     * @return Closure|null
     */
    public function getSummary(): ?Closure
    {
        return $this->summary;
    }

    /**
     * Get the totals to pick from
     *
     * @return list<Total>
     */
    public function totals(): array
    {
        $totals = $this->isSortable() && $this->relation() === null ? $this->fittingTotals() : [];

        if ($this->summary !== null) {
            array_unshift($totals, Total::Own);
        }

        return $this->total === null || in_array($this->total, $totals, true) ? $totals : [$this->total, ...$totals];
    }

    /**
     * Get the name of a total
     *
     * @param Total $total
     * @return string
     */
    public function totalLabel(Total $total): string
    {
        return $total === Total::Own ? Words::of($this->summaryLabel) : $total->label();
    }

    /**
     * Turn a total into HTML
     *
     * @param Total $total
     * @param mixed $value
     * @return string
     */
    public function totalHtml(Total $total, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '<span class="dk-empty">—</span>',
            $total->isCount() => '<span class="dk-number">' . Words::number((int) $value) . '</span>',
            default => $this->formatTotal($total, $value),
        };
    }

    /**
     * Get the totals that fit the kind of column
     *
     * @return list<Total>
     */
    protected function fittingTotals(): array
    {
        return [Total::Filled, Total::Missing, Total::Different];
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
        return Text::escape(Text::plain($value));
    }
}
