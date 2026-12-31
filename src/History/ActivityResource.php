<?php

namespace Doppar\Desk\History;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Pages\SettingsResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

class ActivityResource extends Resource
{
    protected string $entity = Change::class;

    protected ?string $slug = 'activity';

    protected ?string $label = 'Activity';

    protected ?string $singular = 'Change';

    protected ?string $description = 'Who changed what in this panel, and when.';

    protected ?string $group = 'System users';

    protected ?string $title = 'title';

    protected string $icon = 'clock';

    protected int $order = 820;

    /**
     * @var \WeakMap<Model, array{timeline: Timeline, record: Model|null, title: string, url: string|null}>|null
     */
    private ?\WeakMap $found = null;

    /**
     * Describe the grid of the resource
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        $resources = $this->followed();

        return $grid
            ->importable(false)
            ->quickSearch(false)
            ->columns([
                DateColumn::make('created_at')->label('When')->relative()->sortable()->filterable(static fn(Filter $filter): Filter => $filter->named('when')),
                TextColumn::make('user_name')->label('Person')->avatar()->searchable()->filterable(static fn(Filter $filter): Filter => $filter->named('person')->pinned())
                    ->using(static fn(Model $change): string => $change->user_name === '' ? Words::of('Somebody') : (string) $change->user_name),
                BadgeColumn::make('event')->label('What')->filterable(static fn(Filter $filter): Filter => $filter->named('what')->pinned())
                    ->options([
                        Change::CREATED => 'Created',
                        Change::UPDATED => 'Changed',
                        Change::DELETED => 'Deleted',
                        Change::RESTORED => 'Restored',
                        Change::ERASED => 'Deleted forever',
                    ])
                    ->colors([Change::CREATED => 'success', Change::UPDATED => 'info', Change::DELETED => 'danger', Change::RESTORED => 'accent', Change::ERASED => 'danger'])
                    ->icons([Change::CREATED => 'plus', Change::UPDATED => 'pencil', Change::DELETED => 'trash', Change::RESTORED => 'undo', Change::ERASED => 'trash']),
                BadgeColumn::make('resource')->label('Where')->filterable(static fn(Filter $filter): Filter => $filter->named('where')->pinned())
                    ->options(array_map(static fn(Resource $resource): string => $resource->label(), $resources))
                    ->icons(array_map(static fn(Resource $resource): string => $resource->icon(), $resources)),
                TextColumn::make('title')->label('Row')->strong()
                    ->using(fn(Model $change): string => $this->about($change)['title'])
                    ->url(fn(Model $change): ?string => $this->about($change)['url']),
                TextColumn::make('changes')->label('Fields')->using($this->fields(...)),
            ])
            ->details([
                TextColumn::make('action')->label('Action')->using(static fn(Model $change): string => Words::of((string) $change->action)),
                DifferenceColumn::make('difference')->label('Changes')->showing(function (Model $change): string {
                    ['timeline' => $timeline, 'record' => $record] = $this->about($change);

                    return $record === null || !$change instanceof Change ? '' : $timeline->lines($record, $change);
                }),
            ])
            ->emptyText('Nothing has changed yet');
    }

    /**
     * Get the changes of the resources whose history the current user may see
     *
     * @return Builder
     */
    public function query(): Builder
    {
        return parent::query()->whereIn('resource', array_keys($this->followed()));
    }

    /**
     * Describe what is kept of the changes of this resource itself, which is nothing
     *
     * @param History $history
     * @return History
     */
    public function history(History $history): History
    {
        return $history->enabled(false);
    }

    /**
     * Determine if there is a history, before the access rules are asked
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return in_array($action, ['view', 'export'], true) && app(ChangeLog::class)->isReady();
    }

    /**
     * Get the name of the row that changed
     *
     * @param Model $record
     * @return string
     */
    public function titleOf(Model $record): string
    {
        return $this->about($record)['title'];
    }

    /**
     * Find the rows of many changes at once
     *
     * @param list<Model> $records
     * @return void
     */
    public function prepare(array $records): void
    {
        $found = $this->found ??= new \WeakMap();
        $followed = $this->followed();
        $groups = [];

        foreach ($records as $change) {
            if ($change instanceof Change && !isset($found[$change]) && isset($followed[$change->resource])) {
                $groups[$change->resource][] = $change;
            }
        }

        foreach ($groups as $slug => $changes) {
            $this->find($followed[$slug], $changes, $found);
        }
    }

    /**
     * Find the rows of the changes of one resource
     *
     * @param Resource $resource
     * @param list<Change> $changes
     * @param \WeakMap<Model, array{timeline: Timeline, record: Model|null, title: string, url: string|null}> $found
     * @return void
     */
    private function find(Resource $resource, array $changes, \WeakMap $found): void
    {
        $desk = app(DeskManager::class);
        $timeline = $this->timeline($resource);
        $timeline->prepare($changes);
        $isSameForAll = $timeline->isSameForAll();
        $places = [];
        $keys = array_values(array_unique(array_map(static fn(Change $change): string => (string) $change->record_key, $changes)));

        foreach (array_filter([$resource, $desk->deleted($resource)]) as $place) {
            $missing = array_values(array_diff($keys, array_map(strval(...), array_keys($places))));

            foreach ($missing === [] ? [] : $this->rows($place, $missing) as $record) {
                $places[(string) $record->getKey()] = [$place, $record];
            }
        }

        foreach ($changes as $change) {
            [$place, $record] = $places[(string) $change->record_key] ?? [$resource, null];
            $isGone = $record === null && $isSameForAll;
            $found[$change] = $record !== null && $timeline->isOpen($record)
                ? $this->entry($timeline, $resource->titleOf($record), $record, $desk->recordUrl($place, $record))
                : $this->entry($timeline, $isGone ? Text::plain($change->title) : Words::of('Hidden'));
        }
    }

    /**
     * Put together what is known about the row of a change
     *
     * @param Timeline $timeline
     * @param string $title
     * @param Model|null $record
     * @param string|null $url
     * @return array{timeline: Timeline, record: Model|null, title: string, url: string|null}
     */
    private function entry(Timeline $timeline, string $title, ?Model $record = null, ?string $url = null): array
    {
        return ['timeline' => $timeline, 'record' => $record, 'title' => $title, 'url' => $url];
    }

    /**
     * Get the rows of a resource with these keys
     *
     * @param Resource $resource
     * @param list<string> $keys
     * @return list<Model>
     */
    private function rows(Resource $resource, array $keys): array
    {
        if ($resource instanceof SettingsResource) {
            return [$resource->record()];
        }

        $query = new GridQuery($resource, $resource->getGrid());

        return $query->records(array_map($query->castKey(...), $keys), []);
    }

    /**
     * Get the row of a change and what the current user may know about it
     *
     * @param Model $change
     * @return array{timeline: Timeline, record: Model|null, title: string, url: string|null}
     */
    private function about(Model $change): array
    {
        if (!isset($this->found[$change])) {
            $this->prepare([$change]);
        }

        return $this->found[$change] ?? ['timeline' => $this->timeline($this), 'record' => null, 'title' => Words::of('Hidden'), 'url' => null];
    }

    /**
     * Get the names of the fields that changed
     *
     * @param Model $change
     * @return string
     */
    private function fields(Model $change): string
    {
        ['timeline' => $timeline, 'record' => $record] = $this->about($change);

        return $record === null || !$change instanceof Change ? '' : Text::plain(Words::list($timeline->labels($record, $change)));
    }

    /**
     * Get the resources whose history the current user may see
     *
     * @return array<string, Resource>
     */
    private function followed(): array
    {
        return array_filter(
            [...app(DeskManager::class)->all(), ...app(DeskManager::class)->settings()],
            fn(Resource $resource): bool => !$resource instanceof self && $this->timeline($resource)->isOpen()
        );
    }

    /**
     * Get the history of a resource
     *
     * @param Resource $resource
     * @return Timeline
     */
    private function timeline(Resource $resource): Timeline
    {
        return new Timeline($resource, app(DeskManager::class), app(Access::class), app(ChangeLog::class));
    }
}
