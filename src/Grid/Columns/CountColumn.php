<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Total;
use Phaseolies\Database\Entity\Model;

class CountColumn extends NumberColumn
{
    /**
     * Get the relation whose rows are counted for this column
     *
     * @return string|null
     */
    public function counts(): ?string
    {
        return $this->name;
    }

    /**
     * Get the value of a row
     *
     * @param Model $record
     * @return mixed
     */
    public function value(Model $record): mixed
    {
        return $this->using !== null ? ($this->using)($record) : $record->{$this->name . '_count'};
    }

    /**
     * Determine if the value can be changed in the grid
     *
     * @return bool
     */
    public function isEditable(): bool
    {
        return false;
    }

    /**
     * Get the totals that fit the kind of column
     *
     * @return list<Total>
     */
    protected function fittingTotals(): array
    {
        return $this->using === null ? [Total::Sum, Total::Average, Total::Lowest, Total::Highest] : [];
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        throw new \LogicException("The count of \"{$this->name}\" cannot be filtered. Add a RelationFilter to the grid.");
    }
}
