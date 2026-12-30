<?php

namespace Doppar\Desk\Widgets\Concerns;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Filters\DateFilter;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Widgets\Scope;
use Phaseolies\Database\Entity\Builder;

trait ReadsRows
{
    /**
     * @var class-string<Resource>|null
     */
    protected ?string $source = null;

    protected string $filter = '';

    protected ?string $dated = null;

    /**
     * Read the rows of a resource
     *
     * @param class-string<Resource> $resource
     * @return static
     */
    public function of(string $resource): static
    {
        $this->source = $resource;

        return $this;
    }

    /**
     * Keep the rows that meet a filter, written as in the grid
     *
     * @param string $filter
     * @return static
     */
    public function filter(string $filter): static
    {
        $this->filter = trim($filter);

        return $this;
    }

    /**
     * Follow the period of the dashboard, with the column that holds the date of a row
     *
     * @param string $column
     * @return static
     */
    public function over(string $column): static
    {
        $this->dated = $column;

        return $this;
    }

    /**
     * Get the resource whose rows the widget shows
     *
     * @param DeskManager $desk
     * @return Resource|null
     */
    public function resource(DeskManager $desk): ?Resource
    {
        if ($this->source === null) {
            return null;
        }

        return array_find($desk->all(), fn(Resource $resource): bool => $resource::class === $this->source)
            ?? throw new \LogicException("The widget \"{$this->getLabel()}\" needs the resource [{$this->source}], which is not in the panel.");
    }

    /**
     * Get the resource, or say that the widget has none
     *
     * @param Scope $scope
     * @return Resource
     */
    protected function requireResource(Scope $scope): Resource
    {
        return $this->resource($scope->desk)
            ?? throw new \LogicException("The widget \"{$this->getLabel()}\" shows nothing yet. Name its resource with of().");
    }

    /**
     * Get the rows that the widget is about, within a period when it has a date
     *
     * @param Resource $resource
     * @param Period|null $period
     * @return Builder
     */
    protected function rows(Resource $resource, ?Period $period = null): Builder
    {
        $rows = $this->gridQuery($resource, $this->filter)->rows();

        if ($period === null || $this->dated === null) {
            return $rows;
        }

        $format = $this->dateFilter($resource)?->getFormat() ?? 'Y-m-d H:i:s';
        $end = str_contains($format, 'H') ? $period->end : $period->end->modify('+1 day -1 second');

        return $rows->where($this->dated, '>=', $period->start->format($format))->where($this->dated, '<', $end->format($format));
    }

    /**
     * Prepare a filter of the grid, or say what is wrong with it
     *
     * @param Resource $resource
     * @param string $filter
     * @return GridQuery
     */
    protected function gridQuery(Resource $resource, string $filter): GridQuery
    {
        $query = new GridQuery($resource, $resource->getGrid(), $filter);

        if (!$query->filter()->isValid()) {
            throw new \LogicException("The widget \"{$this->getLabel()}\" has a wrong filter. " . implode(' ', $query->filter()->problems));
        }

        return $query;
    }

    /**
     * Write the filter of the widget together with more conditions
     *
     * @param Resource $resource
     * @param string|null $period
     * @param string|null $term
     * @return string
     */
    protected function condition(Resource $resource, ?string $period, ?string $term = null): string
    {
        $date = $this->dated === null || $period === null ? null : $this->dateFilter($resource);
        $more = array_values(array_filter([$date === null ? null : "{$date->getName()}:{$period}", $term]));
        $own = $more !== [] && str_contains($this->filter, ' OR ') ? "({$this->filter})" : $this->filter;

        return trim(implode(' ', [$own, ...$more]));
    }

    /**
     * Get the address of the grid with the rows behind the widget
     *
     * @param Scope $scope
     * @param Resource $resource
     * @param string $filter
     * @return string
     */
    protected function address(Scope $scope, Resource $resource, string $filter): string
    {
        return $scope->desk->resourceUrl($resource) . ($filter === '' ? '' : '?filter=' . rawurlencode($filter));
    }

    /**
     * Get the filter of the grid for the date of a row
     *
     * @param Resource $resource
     * @return DateFilter|null
     */
    protected function dateFilter(Resource $resource): ?DateFilter
    {
        $filter = ($resource->getGrid()->getColumns()[$this->dated ?? ''] ?? null)?->filter();

        return $filter instanceof DateFilter ? $filter : null;
    }
}
