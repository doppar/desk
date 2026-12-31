<?php

namespace Doppar\Desk\Components;

use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Actions\RestoreAction;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\SelectFilter;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Grid\Sequence;
use Doppar\Desk\Grid\Total;
use Doppar\Desk\Grid\View;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\History\Timeline;
use Doppar\Desk\Import\Importer;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Doppar\Desk\Teams\Teams;
use Doppar\Desk\Views\ViewStore;
use Doppar\Ripple\Attributes\Invokable;
use Doppar\Ripple\Attributes\Locked;
use Doppar\Ripple\Attributes\QueryString;
use Doppar\Ripple\Component;
use Phaseolies\Database\Entity\Model;

class GridComponent extends Component
{
    use ChangesRecords;

    #[Locked]
    public string $resource = '';

    #[Locked]
    public string $team = '';

    #[Locked]
    public bool $embedded = false;

    #[QueryString]
    public string $filter = '';

    #[QueryString]
    public string $sort = '';

    #[QueryString]
    public string $view = '';

    #[QueryString]
    public int $page = 1;

    #[QueryString(as: 'rows')]
    public int $perPage = 0;

    #[QueryString]
    public string $columns = '';

    #[QueryString]
    public string $totals = '';

    #[QueryString]
    public string $record = '';

    private ?Resource $source = null;

    private ?Grid $grid = null;

    /**
     * @var array<string, View>|null
     */
    private ?array $savedViews = null;

    /**
     * @var \WeakMap<Model, bool>|null
     */
    private ?\WeakMap $updatable = null;

    /**
     * Remember the company, and open the tab of the address
     *
     * @return void
     */
    public function mount(): void
    {
        $this->openTeam();

        if ($this->view === '' && $this->filter !== '') {
            $this->view = $this->viewWith($this->filter);
        }

        $view = $this->views()[$this->view] ?? null;

        if ($view !== null && $this->filter === '') {
            $this->filter = $view->getFilter();
        }

        if ($view !== null && $this->sort === '') {
            $this->sort = $view->getSort();
        }
    }

    /**
     * Check the access again before every update
     *
     * @return void
     */
    public function hydrateLifecycle(): void
    {
        $this->authorize();
    }

    /**
     * Go back to the first page when the filter changes
     *
     * @param string $property
     * @return void
     */
    public function updated(string $property): void
    {
        if ($property === 'filter') {
            $this->page = 1;
            $this->view = $this->viewWith($this->filter);
        }
    }

    /**
     * Sort by a column, then the other way around, then not at all
     *
     * @param string $column
     * @return void
     */
    #[Invokable]
    public function sortBy(string $column): void
    {
        if (!($this->grid()->getColumns()[$column] ?? null)?->isSortable()) {
            return;
        }

        $this->sort = match ($this->sort) {
            $column => "-{$column}",
            "-{$column}" => '',
            default => $column,
        };
        $this->page = 1;
    }

    /**
     * Sort by a column in one direction, or as usual when there is no column
     *
     * @param string $sort
     * @return void
     */
    #[Invokable]
    public function sortTo(string $sort): void
    {
        $sort = $this->decode($sort);
        $column = $this->grid()->getColumns()[str_starts_with($sort, '-') ? substr($sort, 1) : $sort] ?? null;

        if ($sort === '' || $column?->isSortable()) {
            $this->sort = $sort;
            $this->page = 1;
        }
    }

    /**
     * Open a page
     *
     * @param int $page
     * @return void
     */
    #[Invokable]
    public function goTo(int $page): void
    {
        $this->page = max(1, $page);
    }

    /**
     * Show this many rows on a page
     *
     * @param string $size
     * @return void
     */
    #[Invokable]
    public function resize(string $size): void
    {
        $size = (int) $this->decode($size);
        $this->perPage = $size === $this->grid()->getPerPage() ? 0 : $size;
        $this->page = 1;
    }

    /**
     * Open a tab
     *
     * @param string $name
     * @return void
     */
    #[Invokable]
    public function openView(string $name): void
    {
        $view = $this->views()[$name] ?? null;

        $this->view = $view === null ? '' : $name;
        $this->filter = $view === null ? '' : $view->getFilter();
        $this->sort = $view === null ? '' : $view->getSort();
        $this->page = 1;
    }

    /**
     * Show the rows of an answer
     *
     * @param string $filter
     * @param string $sort
     * @return void
     */
    #[Invokable]
    public function showAnswer(string $filter, string $sort): void
    {
        $this->sort = '';
        $this->sortTo($sort);
        $this->filter = $this->decode($filter);
        $this->updated('filter');
    }

    /**
     * Save the filter as a tab
     *
     * @param string $name
     * @return void
     */
    #[Invokable]
    public function saveView(string $name): void
    {
        $name = mb_substr(trim($this->decode($name)), 0, 60);
        $userId = $this->access()->userId();

        if (!$this->canSaveViews() || !$this->store()->isReady() || $userId === null || $name === '' || !$this->query()->filter()->isValid()) {
            return;
        }

        try {
            $this->view = $this->store()->save($userId, $this->source()->storageKey(), $name, $this->filter, $this->sort);
            $this->savedViews = null;
            $this->toast(Words::of('Saved as ":name".', ['name' => $name]));
        } catch (\InvalidArgumentException $exception) {
            $this->toast($exception->getMessage(), 'danger');
        }
    }

    /**
     * Remove a tab somebody saved
     *
     * @param string $name
     * @return void
     */
    #[Invokable]
    public function deleteView(string $name): void
    {
        $id = ($this->views()[$name] ?? null)?->id();
        $userId = $this->access()->userId();

        if ($id === null || $userId === null) {
            return;
        }

        $this->store()->delete($userId, $this->source()->storageKey(), $id);
        $this->savedViews = null;
        $this->openView('');
        $this->toast(Words::of('View removed.'));
    }

    /**
     * Show these columns in this order
     *
     * @param string $names
     * @return void
     */
    #[Invokable]
    public function showColumns(string $names): void
    {
        $known = $this->grid()->getColumns();
        $names = array_values(array_filter(
            array_unique(explode(',', $this->decode($names))),
            static fn(string $name): bool => isset($known[$name])
        ));

        $this->columns = $names === [] || $names === $this->defaultColumns() ? '' : implode(',', $names);
    }

    /**
     * Show a total under a column, or none
     *
     * @param string $name
     * @param string $total
     * @return void
     */
    #[Invokable]
    public function totalBy(string $name, string $total): void
    {
        $name = $this->decode($name);
        $column = $this->grid()->getColumns()[$name] ?? null;
        $wanted = Total::tryFrom($this->decode($total));

        if ($column === null || ($wanted !== null && !in_array($wanted, $this->grid()->totalsOf($column), true))) {
            return;
        }

        $chosen = $this->chosenTotals();
        unset($chosen[$name]);

        if ($wanted !== null) {
            $chosen[$name] = $wanted;
        }

        $this->totals = match (true) {
            $chosen == $this->defaultTotals() => '',
            $chosen === [] => 'none',
            default => implode(',', array_map(static fn(string $name, Total $total): string => "{$name}:{$total->value}", array_keys($chosen), $chosen)),
        };
    }

    /**
     * Open a row in the side panel
     *
     * @param string $key
     * @return void
     */
    #[Invokable]
    public function open(string $key): void
    {
        $this->record = $this->decode($key);
    }

    /**
     * Go to the next or the previous row in the side panel, on another page when this one ends
     *
     * @param int $way
     * @return void
     */
    #[Invokable]
    public function step(int $way): void
    {
        $query = $this->query();

        if (!$query->filter()->isValid()) {
            return;
        }

        $perPage = $this->pageSize();
        $this->page = max(1, $this->page);
        $keys = $this->keysOf($this->page, $perPage);
        $place = array_search($this->record, $keys, true);

        if ($place === false) {
            return;
        }

        $target = $place + ($way < 0 ? -1 : 1);

        if ($target < 0 && $this->page > 1) {
            $this->page--;
            $keys = $this->keysOf($this->page, $perPage);
            $target = $perPage - 1;
        } elseif ($target === $perPage && isset($keys[$target])) {
            $this->page++;
        }

        $this->record = $keys[$target] ?? $this->record;
    }

    /**
     * Get the keys of the rows of a page, and one more when there is a next page
     *
     * @param int $page
     * @param int $perPage
     * @return list<string>
     */
    private function keysOf(int $page, int $perPage): array
    {
        return array_map(static fn(Model $row): string => (string) $row->getKey(), $this->query()->page([], $this->sortColumn(), $page, $perPage));
    }

    /**
     * Close the side panel
     *
     * @return void
     */
    #[Invokable]
    public function close(): void
    {
        $this->record = '';
    }

    /**
     * Show the rows again after one of them was saved somewhere else
     *
     * @return void
     */
    #[Invokable]
    public function refresh(): void {}

    /**
     * Change one value of a row
     *
     * @param string $key
     * @param string $name
     * @param string $value
     * @return void
     */
    #[Invokable]
    public function edit(string $key, string $name, string $value): void
    {
        $name = $this->decode($name);
        $column = $this->grid()->getDetails()[$name] ?? null;
        $record = $this->query()->find($this->decode($key));

        if ($column === null || !$column->isEditable() || $record === null || !$this->access()->allows($this->source(), 'update', $record)) {
            $this->toast(Words::of('You cannot change this value.'), 'danger');

            return;
        }

        $value = $this->decode($value);

        if ($value === $column->editor($record)['value']) {
            return;
        }

        $problem = $column->problem($value);

        if ($problem !== null) {
            $this->toast($problem, 'danger');

            return;
        }

        if (!$record->isCreatable($name)) {
            throw new \LogicException("Add \"{$name}\" to the creatable attributes of " . $record::class . ' to edit it.');
        }

        try {
            $isSaved = $this->follow($this->source(), $record, function () use ($record, $name, $column, $value): bool {
                $record->{$name} = $column->parse($value);
                app(Boundary::class)->claim($record, $this->source());
                $this->source()->ownSequence()?->enter($record);

                return $record->save();
            });
            $isSaved
                ? $this->toast(Words::of(':field saved.', ['field' => $column->getLabel()]))
                : $this->toast(Words::of(':field could not be saved.', ['field' => $column->getLabel()]), 'danger');
        } catch (\InvalidArgumentException $exception) {
            $this->toast($exception->getMessage(), 'danger');
        } catch (\PDOException $exception) {
            $this->toast($this->refusal($exception), 'danger');
        }
    }

    /**
     * Move a row to the place of another one
     *
     * @param string $key
     * @param string $target
     * @return void
     */
    #[Invokable]
    public function move(string $key, string $target): void
    {
        $record = $this->query()->find($this->decode($key));

        if ($record !== null) {
            $this->moveTo($record, $this->decode($target));
        }
    }

    /**
     * Move a row to the top, to the bottom or to a place in between, among the rows that show
     *
     * @param string $key
     * @param string $place
     * @return void
     */
    #[Invokable]
    public function place(string $key, string $place): void
    {
        $sequence = $this->sequence();
        $record = $this->query()->find($this->decode($key));
        $place = $this->decode($place);

        if ($sequence === null || $record === null || !$this->query()->filter()->isValid()) {
            return;
        }

        $find = function (string $direction, int $offset = 0) use ($sequence, $record): ?string {
            $rows = $this->query()->rows()->withoutEagerLoad();

            foreach ($sequence->isBetween() ? [] : $sequence->scopeOf($record) as $name => $value) {
                $value === null ? $rows->whereNull($name) : $rows->where($name, $value);
            }

            $sequence->sort($rows, $direction);
            $row = $rows->orderBy($this->query()->keyName(), $direction)->limit(1)->offset($offset)->first();

            return $row instanceof Model ? (string) $row->getKey() : null;
        };
        $target = ($place === 'last' ? null : $find('ASC', max(0, (int) $place - 1))) ?? $find('DESC');

        if ($target !== null) {
            $this->moveTo($record, $target);
        }
    }

    /**
     * Move a row past the last or the first one of the page, and open the page where it is then
     *
     * @param string $key
     * @param string $way
     * @return void
     */
    #[Invokable]
    public function nudge(string $key, string $way): void
    {
        $key = $this->decode($key);
        $record = $this->query()->find($key);
        $step = (int) $this->decode($way) < 0 ? -1 : 1;
        $perPage = $this->pageSize();
        $page = max(1, $this->page);

        if ($record === null || !$this->isOrdered() || !$this->query()->filter()->isValid()) {
            return;
        }

        $keys = $this->keysOf($page, $perPage);
        $place = array_search($key, $keys, true);

        if ($place === false) {
            return;
        }

        $target = $keys[$place + $step] ?? null;

        if ($target === null && $step < 0 && $page > 1) {
            $target = $this->keysOf($page - 1, $perPage)[$perPage - 1] ?? null;
        }

        if ($target !== null && $this->moveTo($record, $target) && ($place + $step < 0 || $place + $step === $perPage)) {
            $this->page = $page + $step;
        }
    }

    /**
     * Move a row to the place of another one and offer to bring it back
     *
     * @param Model $record
     * @param string $target
     * @return bool
     */
    private function moveTo(Model $record, string $target): bool
    {
        $sequence = $this->sequence();
        $query = $this->query();
        $key = (string) $record->getKey();

        if ($sequence === null || !$this->mayMove($record)) {
            $this->toast(Words::of('You cannot move this row.'), 'danger');

            return false;
        }

        if ($key === $target) {
            return false;
        }

        $scope = $sequence->scopeOf($record);

        try {
            $back = $sequence->move($query->castKey($key), $query->castKey($target), $scope, fn(int $place): mixed => $sequence->isBetween()
                ? $sequence->put($query->castKey($key), $place, $scope)
                : $this->follow($this->source(), $moved = $query->find($key) ?? $record, static function () use ($sequence, $moved, $place): void {
                    $sequence->assign($moved, $place);

                    if (!$moved->save()) {
                        throw new \RuntimeException(Words::of('This could not be saved.'));
                    }
                }, 'Move'));
        } catch (\RuntimeException $exception) {
            $this->toast($this->refusal($exception), 'danger');

            return false;
        }

        if ($back === null) {
            $this->toast(Words::of('The row could not be moved, because the other one is gone or in another group.'), 'danger');

            return false;
        }

        $this->dispatchBrowserEvent('desk:moved', ['message' => Words::of('":title" moved.', ['title' => $this->source()->titleOf($record)]), 'key' => $key, 'back' => $back]);

        return true;
    }

    /**
     * Run an action on the given rows, or on every row that meets the filter
     *
     * @param string $name
     * @param string $keys
     * @return void
     */
    #[Invokable]
    public function run(string $name, string $keys): void
    {
        $action = $this->grid()->getActions()[$this->decode($name)] ?? null;
        $keys = $this->decode($keys);

        if ($action === null || $keys === '' || !$this->query()->filter()->isValid()) {
            return;
        }

        $this->runOn($this->source(), $action, $keys);
    }

    /**
     * Bring deleted rows back
     *
     * @param string $keys
     * @return void
     */
    #[Invokable]
    public function restore(string $keys): void
    {
        $deleted = $this->desk()->deleted($this->source());
        $keys = $this->decode($keys);

        if ($deleted !== null && $keys !== '' && $keys !== '*') {
            $this->runOn($deleted, RestoreAction::make(), $keys);
        }
    }

    /**
     * Run an action on the chosen rows of a resource and tell how it went
     *
     * @param Resource $source
     * @param Action $action
     * @param string $keys
     * @return void
     */
    private function runOn(Resource $source, Action $action, string $keys): void
    {
        $limit = $this->desk()->selectionLimit();
        $records = $this->selected($source, $keys, $limit);

        if (count($records) > $limit) {
            $this->toast(Words::count($limit, 'An action can run on :count row at once. Narrow the filter down.', 'An action can run on :count rows at once. Narrow the filter down.'), 'danger');

            return;
        }

        $done = [];
        $error = null;

        foreach ($records as $record) {
            if (!$this->mayRun($this->access(), $source, $action, $record)) {
                continue;
            }

            try {
                $this->perform($source, $action, $record);
                $done[] = $record;
            } catch (\RuntimeException $exception) {
                $error = $this->refusal($exception);

                break;
            }
        }

        $this->dispatchBrowserEvent('desk:ran', ['done' => count($done)]);
        $undo = $this->restorable($this->desk()->deleted($source), $this->access(), $done);
        $this->report($action, count($done), count($records), $error, $undo);
        $this->closeMissingRecord();
    }

    /**
     * Get the HTML
     *
     * @return mixed
     */
    public function render(): mixed
    {
        $grid = $this->grid();
        $query = $this->query();
        $perPage = $this->pageSize();
        $columns = $this->shownColumns();
        $isValid = $query->filter()->isValid();
        $hasForm = !$this->source()->getForm()->isEmpty();
        $total = $isValid && $grid->isCounted() ? $query->rows()->count() : null;

        if ($total !== null) {
            $this->page = min($this->page, max(1, (int) ceil($total / $perPage)));
        }

        $this->page = max(1, $this->page);
        $rows = $isValid ? $query->page(array_values($columns), $this->sortColumn(), $this->page, $perPage) : [];
        $hasMore = count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);

        $opened = $this->opened();
        $place = $opened === null ? null : array_find_key($rows, static fn(Model $row): bool => (string) $row->getKey() === (string) $opened->getKey());
        $selectable = array_filter($grid->getActions(), static fn(Action $action): bool => $action->isOnSelection());
        $deleted = $this->desk()->deleted($this->source());
        $timeline = new Timeline($this->source(), $this->desk(), $this->access(), app(ChangeLog::class));
        $canExport = $grid->isExportable() && $this->access()->allows($this->source(), 'export');
        $sequence = $this->isOrdered() && (count($rows) > 1 || $this->page > 1) ? $this->sequence() : null;
        $movable = $sequence === null ? [] : array_filter($rows, $this->mayMove(...));

        return view('desk::grid', [
            'source' => $this->source(),
            'grid' => $grid,
            'shown' => $columns,
            'rows' => $rows,
            'total' => $total,
            'chosen' => $this->chosenTotals(),
            'totals' => $rows === [] ? [] : $this->totalsOf($query, $columns),
            'first' => $rows === [] ? 0 : ($this->page - 1) * $perPage + 1,
            'last' => $rows === [] ? 0 : ($this->page - 1) * $perPage + count($rows),
            'hasMore' => $hasMore,
            'pages' => $total === null ? null : max(1, (int) ceil($total / $perPage)),
            'steps' => $total === null ? [] : $this->steps($this->page, max(1, (int) ceil($total / $perPage))),
            'size' => $perPage,
            'problems' => $query->filter()->problems,
            'tabs' => $this->views(),
            'canSave' => $this->canSaveViews() && $this->store()->isReady() && $this->filter !== '' && $this->view === '' && $isValid,
            'searchHint' => $grid->isAskable() ? Words::of('Search or ask') : Words::of('Search'),
            'sorted' => $this->sortColumn(),
            'selectable' => $selectable,
            'canSelect' => $selectable !== [] || $canExport,
            'actionsOf' => fn(Model $record): array => array_values($this->actionsFor($this->access(), $this->source(), $grid->getActions(), $record)),
            'createUrl' => $hasForm && $this->access()->allows($this->source(), 'create') ? $this->desk()->recordUrl($this->source()) : null,
            'editUrl' => fn(Model $record): ?string => $hasForm && $this->canUpdate($record) ? $this->desk()->editUrl($this->source(), $record) : null,
            'duplicateUrl' => fn(Model $record): ?string => $hasForm && $this->access()->mayDuplicate($this->source(), $record) ? $this->desk()->duplicateUrl($this->source(), $record) : null,
            'canReorder' => $movable !== [],
            'canMove' => static fn(Model $record): bool => in_array($record, $movable, true),
            'groupOf' => static fn(Model $record): string => $sequence === null ? '' : $sequence->groupOf($record),
            'parentUrl' => $this->parentUrl(),
            'parentTitle' => $this->parentTitle(),
            'deletedUrl' => $deleted === null ? null : $this->desk()->resourceUrl($deleted),
            'attachUrl' => $this->source() instanceof RelatedResource && $this->source()->canAttach() ? $this->desk()->resourceUrl($this->source(), 'attach') : null,
            'canExport' => $canExport,
            'canImport' => Importer::isOffered($this->source(), $this->access()),
            'canEdit' => fn(Column $column, Model $record): bool => $column->isEditable() && $this->canUpdate($record),
            'hasHistory' => $timeline->isOpen() ? $timeline->isOpen(...) : static fn(Model $record): bool => false,
            'opened' => $opened,
            'openedUrl' => $opened === null ? null : $this->desk()->recordUrl($this->source(), $opened),
            'faces' => $opened === null ? [] : $this->facesOf($opened),
            'isFirst' => $place === null || ($place === 0 && $this->page === 1),
            'isLast' => $place === null || ($place === count($rows) - 1 && !$hasMore),
            'example' => $this->example(),
        ]);
    }

    /**
     * Get the address of the page above this one
     *
     * @return string|null
     */
    private function parentUrl(): ?string
    {
        $source = $this->source();

        return match (true) {
            $source instanceof DeletedResource => $this->desk()->resourceUrl($source->source()),
            $source instanceof RelatedResource => $this->desk()->recordUrl($source->parent(), $source->parentRecord()) . '?related=' . rawurlencode($source->name()),
            default => null,
        };
    }

    /**
     * Get the name of the page above this one
     *
     * @return string
     */
    private function parentTitle(): string
    {
        $source = $this->source();

        return match (true) {
            $source instanceof DeletedResource => $source->source()->label(),
            $source instanceof RelatedResource => $source->parent()->titleOf($source->parentRecord()),
            default => '',
        };
    }

    /**
     * Get the page numbers to show, with null for a gap
     *
     * @param int $page
     * @param int $pages
     * @return list<int|null>
     */
    private function steps(int $page, int $pages): array
    {
        $from = max(1, min($page - 1, $pages - 4));
        $to = min($pages, max($page + 1, 5));
        $steps = range($from, $to);

        if ($from > 1) {
            array_splice($steps, 0, 0, $from === 2 ? [1] : ($from === 3 ? [1, 2] : [1, null]));
        }

        if ($to < $pages) {
            array_push($steps, ...($to === $pages - 1 ? [$pages] : ($to === $pages - 2 ? [$pages - 1, $pages] : [null, $pages])));
        }

        return $steps;
    }

    /**
     * Get a filter to show as an example
     *
     * @return string
     */
    private function example(): string
    {
        $filters = $this->grid()->getFilters();

        foreach ($filters as $name => $filter) {
            if ($filter instanceof SelectFilter && $filter->getOptions() !== []) {
                return "{$name}:" . $filter->token(array_key_first($filter->getOptions()));
            }
        }

        return $filters === [] ? Words::of('a word') : array_key_first($filters) . ':';
    }

    /**
     * Determine if the current user may change a row, asked once per row
     *
     * @param Model $record
     * @return bool
     */
    private function canUpdate(Model $record): bool
    {
        $this->updatable ??= new \WeakMap();

        return $this->updatable[$record] ??= $this->access()->allows($this->source(), 'update', $record);
    }

    /**
     * Get the order that people gave the rows
     *
     * @return Sequence|null
     */
    private function sequence(): ?Sequence
    {
        return $this->source()->sequence($this->grid());
    }

    /**
     * Determine if the rows show in the order that people gave them
     *
     * @return bool
     */
    private function isOrdered(): bool
    {
        $order = $this->grid()->getOrder();

        return $order !== null && $this->sortColumn() === $order['column'];
    }

    /**
     * Determine if the current user may move a row to another place
     *
     * @param Model $record
     * @return bool
     */
    private function mayMove(Model $record): bool
    {
        return $this->source() instanceof RelatedResource ? $this->source()->mayMove($record) : $this->canUpdate($record);
    }

    /**
     * Get the selected rows, and one more when there are too many
     *
     * @param Resource $source
     * @param string $keys
     * @param int $limit
     * @return list<Model>
     */
    private function selected(Resource $source, string $keys, int $limit): array
    {
        $query = $this->query();
        $rows = $keys === '*'
            ? $query->rows()
            : $source->records()->whereIn($query->keyName(), array_map($query->castKey(...), array_unique(explode(',', $keys))));

        return array_values($rows->orderBy($query->keyName())->limit($limit + 1)->get()->all());
    }

    /**
     * Tell what an action did
     *
     * @param Action $action
     * @param int $done
     * @param int $asked
     * @param string|null $error
     * @param list<string> $undo
     * @return void
     */
    private function report(Action $action, int $done, int $asked, ?string $error, array $undo = []): void
    {
        if ($error !== null) {
            $this->toast($done === 0 ? $error : "{$error} " . Words::count($asked, ':done of :count row was done before.', ':done of :count rows were done before.', ['done' => Words::number($done)]), 'danger', $undo);

            return;
        }

        if ($done === 0) {
            $this->toast(Words::of('Nothing was changed. You may not have access to these rows.'), 'danger');

            return;
        }

        $skipped = $asked - $done;
        $this->toast($action->message($done) . ($skipped > 0 ? ' ' . Words::of(':count skipped.', ['count' => Words::number($skipped)]) : ''), undo: $undo);
    }

    /**
     * Close the side panel when its row is gone
     *
     * @return void
     */
    private function closeMissingRecord(): void
    {
        if ($this->record !== '' && $this->query()->find($this->record) === null) {
            $this->record = '';
        }
    }

    /**
     * Get the row in the side panel
     *
     * @return Model|null
     */
    private function opened(): ?Model
    {
        $record = $this->query()->find($this->record, array_values($this->grid()->getDetails()));

        return $record !== null && $this->access()->allows($this->source(), 'view', $record) ? $record : null;
    }

    /**
     * Get what the side panel shows of a row, first what is always there and then every tab
     *
     * @param Model $record
     * @return list<array{label: string, blocks: list<array<string, mixed>>}>
     */
    private function facesOf(Model $record): array
    {
        $overview = (new Presenter($this->source(), $this->desk(), $this->access()))->present($record);

        return [['label' => '', 'blocks' => $overview['blocks']], ...array_values($overview['tabs'])];
    }

    /**
     * Get the tabs of the grid and those somebody saved
     *
     * @return array<string, View>
     */
    private function views(): array
    {
        if ($this->savedViews === null) {
            $userId = $this->canSaveViews() ? $this->access()->userId() : null;
            $this->savedViews = $userId === null ? [] : $this->store()->all($userId, $this->source()->storageKey());
        }

        return [...$this->grid()->getViews(), ...$this->savedViews];
    }

    /**
     * Find the tab that has a filter
     *
     * @param string $filter
     * @return string
     */
    private function viewWith(string $filter): string
    {
        foreach ($this->views() as $name => $view) {
            if ($view->getFilter() !== '' && $view->getFilter() === trim($filter)) {
                return $name;
            }
        }

        return '';
    }

    /**
     * Determine if people can save tabs
     *
     * @return bool
     */
    private function canSaveViews(): bool
    {
        return (bool) config('desk.saved_views', true);
    }

    /**
     * Get the columns to show, in order
     *
     * @return array<string, Column>
     */
    private function shownColumns(): array
    {
        $known = $this->grid()->getColumns();
        $shown = [];

        foreach ($this->columns === '' ? $this->defaultColumns() : explode(',', $this->columns) as $name) {
            if (isset($known[$name])) {
                $shown[$name] = $known[$name];
            }
        }

        return $shown === [] ? $known : $shown;
    }

    /**
     * Get the totals under the shown columns, ready to show
     *
     * @param GridQuery $query
     * @param array<string, Column> $columns
     * @return array<string, array{label: string, html: string}>
     */
    private function totalsOf(GridQuery $query, array $columns): array
    {
        $chosen = array_intersect_key($this->chosenTotals(), $columns);
        $values = $chosen === [] ? [] : $query->totals($chosen);
        $totals = [];

        foreach ($chosen as $name => $total) {
            $totals[$name] = ['label' => $columns[$name]->totalLabel($total), 'html' => $columns[$name]->totalHtml($total, $values[$name])];
        }

        return $totals;
    }

    /**
     * Get the totals of the address, or those that show at first
     *
     * @return array<string, Total>
     */
    private function chosenTotals(): array
    {
        if ($this->totals === '' || $this->totals === 'none') {
            return $this->totals === '' ? $this->defaultTotals() : [];
        }

        $known = $this->grid()->getColumns();
        $chosen = [];

        foreach (explode(',', $this->totals) as $part) {
            [$name, $total] = [...explode(':', $part, 2), ''];
            $total = Total::tryFrom($total);

            if (isset($known[$name]) && $total !== null && in_array($total, $this->grid()->totalsOf($known[$name]), true)) {
                $chosen[$name] = $total;
            }
        }

        return $chosen;
    }

    /**
     * Get the totals that show at first
     *
     * @return array<string, Total>
     */
    private function defaultTotals(): array
    {
        return array_filter(array_map(static fn(Column $column): ?Total => $column->getTotal(), $this->grid()->getColumns()));
    }

    /**
     * Get the names of the columns that are shown at first
     *
     * @return list<string>
     */
    private function defaultColumns(): array
    {
        return array_keys(array_filter($this->grid()->getColumns(), static fn(Column $column): bool => !$column->isHidden()));
    }

    /**
     * Get the column to sort by, which has to be a sortable one
     *
     * @return string
     */
    private function sortColumn(): string
    {
        $column = $this->grid()->getColumns()[ltrim($this->sort, '-')] ?? null;

        return $column?->isSortable() ? $this->sort : $this->grid()->getSort();
    }

    /**
     * Get the number of rows on a page
     *
     * @return int
     */
    private function pageSize(): int
    {
        return in_array($this->perPage, $this->grid()->getPageSizes(), true) ? $this->perPage : $this->grid()->getPerPage();
    }

    /**
     * Show a message in the corner
     *
     * @param string $message
     * @param string $tone
     * @param list<string> $undo
     * @return void
     */
    private function toast(string $message, string $tone = 'success', array $undo = []): void
    {
        $this->dispatchBrowserEvent('desk:toast', ['message' => $message, 'tone' => $tone, 'undo' => $undo]);
    }

    /**
     * Read an argument that the browser marked and encoded, so that no value changes its type on the way
     *
     * @param string $value
     * @return string
     */
    private function decode(string $value): string
    {
        return str_starts_with($value, '=') ? rawurldecode(substr($value, 1)) : $value;
    }

    /**
     * Stop when the current user may not see the resource
     *
     * @return void
     */
    private function authorize(): void
    {
        app(Languages::class)->current();
        $this->openTeam();

        if (!$this->access()->allows($this->source(), 'view')) {
            abort(403, Words::of('You do not have access to this page.'));
        }
    }

    /**
     * Open the company that the grid belongs to, because its updates have no address of their own
     *
     * @return void
     */
    private function openTeam(): void
    {
        $teams = app(Teams::class);

        if (!$teams->isOn()) {
            return;
        }

        if ($this->team === '') {
            $this->team = $teams->key();

            return;
        }

        $team = $teams->findByKey($this->team);

        if ($team === null || !$this->access()->mayOpenTeam($team)) {
            abort(403, Words::of('You do not have access to this page.'));
        } else {
            $teams->open($team);
        }
    }

    /**
     * Get the query of the grid
     *
     * @return GridQuery
     */
    private function query(): GridQuery
    {
        return new GridQuery($this->source(), $this->grid(), $this->filter);
    }

    /**
     * Get the grid
     *
     * @return Grid
     */
    private function grid(): Grid
    {
        return $this->grid ??= $this->source()->getGrid();
    }

    /**
     * Get the panel
     *
     * @return DeskManager
     */
    private function desk(): DeskManager
    {
        return app(DeskManager::class);
    }

    /**
     * Get the resource
     *
     * @return Resource
     */
    private function source(): Resource
    {
        return $this->source ??= $this->desk()->findOrAbort($this->resource);
    }

    /**
     * Get the access rules
     *
     * @return Access
     */
    private function access(): Access
    {
        return app(Access::class);
    }

    /**
     * Get the storage of saved tabs
     *
     * @return ViewStore
     */
    private function store(): ViewStore
    {
        return app(ViewStore::class);
    }
}
