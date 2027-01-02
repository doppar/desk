<?php

namespace Doppar\Desk\Grid;

use Doppar\Desk\Ask\Assistant;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\MeaningFilter;
use Doppar\Desk\Support\Words;

class Grid
{
    /**
     * @var array<string, Column>
     */
    protected array $columns = [];

    /**
     * @var array<string, Column>
     */
    protected array $details = [];

    /**
     * @var array<string, Filter>
     */
    protected array $filters = [];

    /**
     * @var array<string, View>
     */
    protected array $views = [];

    /**
     * @var array<string, Action>
     */
    protected array $actions = [];

    protected string $sort = '';

    /**
     * @var array{column: string, within: list<string>}|null
     */
    protected ?array $order = null;

    protected int $perPage = 25;

    protected bool $counted = true;

    protected bool $askable = true;

    protected bool $exportable = true;

    protected bool $importable = true;

    protected ?bool $restorable = null;

    /**
     * @var list<string>|bool|null
     */
    protected array|bool|null $quickSearch = null;

    protected bool $fullText = false;

    /**
     * @var list<string>
     */
    protected array $meaning = [];

    protected string $meaningName = 'about';

    protected ?MeaningFilter $meaningFilter = null;

    protected ?string $emptyText = null;

    /**
     * Set the columns
     *
     * @param list<Column> $columns
     * @return static
     */
    public function columns(array $columns): static
    {
        $this->columns = [];

        foreach ($columns as $column) {
            $this->columns[$column->getName()] = $column;
        }

        return $this;
    }

    /**
     * Add filters besides those of the filterable columns
     *
     * @param list<Filter> $filters
     * @return static
     */
    public function filters(array $filters): static
    {
        $this->filters = [];

        foreach ($filters as $filter) {
            $this->filters[$filter->getName()] = $filter;
        }

        return $this;
    }

    /**
     * Set the tabs above the grid
     *
     * @param list<View> $views
     * @return static
     */
    public function views(array $views): static
    {
        $this->views = [];

        foreach ($views as $view) {
            $this->views[$view->getName()] = $view;
        }

        return $this;
    }

    /**
     * Set what people can do with rows
     *
     * @param list<Action> $actions
     * @return static
     */
    public function actions(array $actions): static
    {
        $this->actions = [];

        foreach ($actions as $action) {
            $this->actions[$action->getName()] = $action;
        }

        return $this;
    }

    /**
     * Show more values in the side panel than there are columns
     *
     * @param list<Column> $details
     * @return static
     */
    public function details(array $details): static
    {
        $this->details = [];

        foreach ($details as $column) {
            $this->details[$column->getName()] = $column;
        }

        return $this;
    }

    /**
     * Set the column to sort by at first, with a minus in front for the highest first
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
     * Let people put the rows in an order of their own, kept as numbers in a column, for all rows or for each group
     *
     * @param string|false $column
     * @param string|list<string> $within
     * @return static
     */
    public function reorderable(string|false $column = 'position', string|array $within = []): static
    {
        $this->order = $column === false ? null : ['column' => $column, 'within' => (array) $within];

        return $this;
    }

    /**
     * Set the number of rows on a page
     *
     * @param int $perPage
     * @return static
     */
    public function perPage(int $perPage): static
    {
        $this->perPage = max(1, $perPage);

        return $this;
    }

    /**
     * Leave out every count, so that a huge table stays fast
     *
     * @return static
     */
    public function countless(): static
    {
        $this->counted = false;

        return $this;
    }

    /**
     * Set the text for a grid without rows
     *
     * @param string $text
     * @return static
     */
    public function emptyText(string $text): static
    {
        $this->emptyText = $text;

        return $this;
    }

    /**
     * Let people ask for rows in their own words, when the settings name an assistant
     *
     * @param bool $askable
     * @return static
     */
    public function askable(bool $askable = true): static
    {
        $this->askable = $askable;

        return $this;
    }

    /**
     * Let people save the rows as a file
     *
     * @param bool $exportable
     * @return static
     */
    public function exportable(bool $exportable = true): static
    {
        $this->exportable = $exportable;

        return $this;
    }

    /**
     * Let people add and change rows with a file
     *
     * @param bool $importable
     * @return static
     */
    public function importable(bool $importable = true): static
    {
        $this->importable = $importable;

        return $this;
    }

    /**
     * Let people see and restore deleted rows, which is on when the entity keeps them and the grid can delete rows
     *
     * @param bool $restorable
     * @return static
     */
    public function restorable(bool $restorable = true): static
    {
        $this->restorable = $restorable;

        return $this;
    }

    /**
     * Let people find rows from any page, in the searchable columns of the table or in the ones listed here
     *
     * @param list<string>|bool $columns
     * @return static
     */
    public function quickSearch(array|bool $columns = true): static
    {
        $this->quickSearch = $columns;

        return $this;
    }

    /**
     * Search with Doppar Compass instead of looking in the searchable columns
     *
     * @param bool $fullText
     * @return static
     */
    public function fullTextSearch(bool $fullText = true): static
    {
        $this->fullText = $fullText;

        return $this;
    }

    /**
     * Let people find rows by what these columns mean, with a filter of this name
     *
     * @param list<string> $columns
     * @param string $name
     * @return static
     */
    public function searchByMeaning(array $columns, string $name = 'about'): static
    {
        $this->meaning = $columns;
        $this->meaningName = $name;

        return $this;
    }

    /**
     * Set the filter that finds rows by their meaning
     *
     * @param MeaningFilter|null $filter
     * @return static
     */
    public function meaningFilter(?MeaningFilter $filter): static
    {
        $this->meaningFilter = $filter;

        return $this;
    }

    /**
     * Get the columns
     *
     * @return array<string, Column>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * Get the values of the side panel
     *
     * @return array<string, Column>
     */
    public function getDetails(): array
    {
        return $this->columns + $this->details;
    }

    /**
     * Get every filter by the name that is typed
     *
     * @return array<string, Filter>
     */
    public function getFilters(): array
    {
        $filters = [];

        foreach ($this->columns as $column) {
            $filter = $column->filter();

            if ($filter !== null) {
                $filters[$filter->getName()] = $filter;
            }
        }

        $filters = [...$filters, ...$this->filters];

        return $this->meaningFilter === null ? $filters : $filters + [$this->meaningFilter->getName() => $this->meaningFilter];
    }

    /**
     * Get the tabs above the grid
     *
     * @return array<string, View>
     */
    public function getViews(): array
    {
        return $this->views;
    }

    /**
     * Get what people can do with rows
     *
     * @return array<string, Action>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * Get the columns that are searched
     *
     * @return list<string>
     */
    public function getSearchable(): array
    {
        return array_keys(array_filter($this->columns, static fn(Column $column): bool => $column->isSearchable()));
    }

    /**
     * Determine if rows are searched with Doppar Compass
     *
     * @return bool
     */
    public function isFullText(): bool
    {
        return $this->fullText;
    }

    /**
     * Determine if people can search for loose words
     *
     * @return bool
     */
    public function isSearchable(): bool
    {
        return $this->fullText || $this->getSearchable() !== [];
    }

    /**
     * Get the columns to look in from any page, or whether to do that at all
     *
     * @return list<string>|bool|null
     */
    public function getQuickSearch(): array|bool|null
    {
        return $this->quickSearch;
    }

    /**
     * Get the columns whose meaning is searched
     *
     * @return list<string>
     */
    public function getMeaning(): array
    {
        return $this->meaning;
    }

    /**
     * Get the name of the filter that finds rows by their meaning
     *
     * @return string
     */
    public function getMeaningName(): string
    {
        return $this->meaningName;
    }

    /**
     * Get the column to sort by at first
     *
     * @return string
     */
    public function getSort(): string
    {
        return $this->order['column'] ?? $this->sort;
    }

    /**
     * Get the column that holds the order of people, and the columns of its groups
     *
     * @return array{column: string, within: list<string>}|null
     */
    public function getOrder(): ?array
    {
        return $this->order;
    }

    /**
     * Get the number of rows on a page
     *
     * @return int
     */
    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /**
     * Get the page sizes to pick from
     *
     * @return list<int>
     */
    public function getPageSizes(): array
    {
        $sizes = array_unique([10, 25, 50, 100, $this->perPage]);
        sort($sizes);

        return $sizes;
    }

    /**
     * Get the totals to pick from for a column, which are only the chosen ones when counting is too slow
     *
     * @param Column $column
     * @return list<Total>
     */
    public function totalsOf(Column $column): array
    {
        return $this->isCounted() ? $column->totals() : array_filter([$column->getTotal()]);
    }

    /**
     * Determine if rows are counted
     *
     * @return bool
     */
    public function isCounted(): bool
    {
        return $this->counted;
    }

    /**
     * Get the text for a grid without rows
     *
     * @return string|null
     */
    public function getEmptyText(): ?string
    {
        return $this->emptyText === null ? null : Words::of($this->emptyText);
    }

    /**
     * Determine if people can ask for rows in their own words
     *
     * @return bool
     */
    public function isAskable(): bool
    {
        return $this->askable && $this->getFilters() !== [] && app(Assistant::class)->isOn();
    }

    /**
     * Determine if people can save the rows as a file
     *
     * @return bool
     */
    public function isExportable(): bool
    {
        return $this->exportable;
    }

    /**
     * Determine if people can add and change rows with a file
     *
     * @return bool
     */
    public function isImportable(): bool
    {
        return $this->importable;
    }

    /**
     * Determine if people can see and restore deleted rows
     *
     * @return bool
     */
    public function isRestorable(): bool
    {
        return $this->restorable ?? array_any($this->actions, static fn(Action $action): bool => $action instanceof DeleteAction);
    }
}
