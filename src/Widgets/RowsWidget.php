<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Widgets\Concerns\ReadsRows;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class RowsWidget extends Widget
{
    use ReadsRows;

    private const COLUMNS = 3;

    protected int $width = 2;

    /**
     * @var list<string>
     */
    protected array $columns = [];

    protected ?string $sort = null;

    protected int $limit = 5;

    /**
     * Show these columns of the grid
     *
     * @param list<string> $columns
     * @return static
     */
    public function columns(array $columns): static
    {
        $this->columns = $columns;

        return $this;
    }

    /**
     * Sort by a column, with a "-" in front for the highest first
     *
     * @param string $sort
     * @return static
     */
    public function sort(string $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    /**
     * Show at most this many rows
     *
     * @param int $limit
     * @return static
     */
    public function limit(int $limit): static
    {
        $this->limit = max(1, min(50, $limit));

        return $this;
    }

    /**
     * Determine if the widget follows the period of the dashboard
     *
     * @return bool
     */
    public function isDated(): bool
    {
        return $this->dated !== null;
    }

    /**
     * Get the kind of widget for the browser
     *
     * @return string
     */
    public function kind(): string
    {
        return 'rows';
    }

    /**
     * Get what the widget shows
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    public function data(Scope $scope): array
    {
        $resource = $this->requireResource($scope);

        if ($this->dated !== null && $this->dateFilter($resource) === null) {
            throw new \LogicException("The widget \"{$this->getLabel()}\" needs a date column \"{$this->dated}\" that is filterable.");
        }

        $grid = $resource->getGrid();
        $columns = $this->shown($grid);
        $filter = $this->condition($resource, $scope->text);
        $query = $this->gridQuery($resource, $filter);
        $rows = array_slice($query->page($columns, $this->sort ?? $query->order(), 1, $this->limit), 0, $this->limit);

        return [
            'html' => $rows === [] ? '' : $this->table($scope, $resource, $columns, $rows),
            'empty' => $grid->getEmptyText() ?? Words::of('There are no :names here yet', ['names' => Words::inside($resource->label())]),
            'url' => $this->address($scope, $resource, $filter),
        ];
    }

    /**
     * Get the columns to show
     *
     * @param Grid $grid
     * @return list<Column>
     */
    private function shown(Grid $grid): array
    {
        $all = $grid->getColumns();

        if ($this->columns === []) {
            $usual = array_filter($all, static fn(Column $column): bool => !$column->isHidden() && $column->getName() !== 'id');

            return array_slice(array_values($usual), 0, self::COLUMNS);
        }

        return array_map(
            fn(string $name): Column => $all[$name] ?? throw new \LogicException("The widget \"{$this->getLabel()}\" asks for the column \"{$name}\", which the grid does not have."),
            $this->columns
        );
    }

    /**
     * Write the rows as a table
     *
     * @param Scope $scope
     * @param Resource $resource
     * @param list<Column> $columns
     * @param list<Model> $rows
     * @return string
     */
    private function table(Scope $scope, Resource $resource, array $columns, array $rows): string
    {
        $hasForm = !$resource->getForm()->isEmpty();
        $head = '';
        $body = '';

        foreach ($columns as $column) {
            $head .= '<th class="dk-align-' . Text::escape($column->getAlign()) . '" scope="col">' . Text::escape($column->getLabel()) . '</th>';
        }

        foreach ($rows as $row) {
            $url = $hasForm && $scope->access->allows($resource, 'view', $row) && $scope->access->allows($resource, 'update', $row)
                ? $scope->desk->recordUrl($resource, $row)
                : null;
            $body .= $url === null ? '<tr>' : '<tr data-url="' . Text::escape($url) . '">';

            foreach ($columns as $place => $column) {
                $html = $column->html($row);
                $isLinked = $place === 0 && $url !== null && !str_contains($html, '<a ');
                $body .= '<td class="dk-align-' . Text::escape($column->getAlign()) . '"><div class="dk-cell">'
                    . ($isLinked ? '<a class="dk-link" href="' . Text::escape($url) . '">' . $html . '</a>' : $html) . '</div></td>';
            }

            $body .= '</tr>';
        }

        return "<table><thead><tr>{$head}</tr></thead><tbody>{$body}</tbody></table>";
    }
}
