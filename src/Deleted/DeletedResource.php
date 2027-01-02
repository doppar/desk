<?php

namespace Doppar\Desk\Deleted;

use Doppar\Desk\Grid\Actions\ForceDeleteAction;
use Doppar\Desk\Grid\Actions\RestoreAction;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class DeletedResource extends Resource
{
    public const SUFFIX = ':deleted';

    /**
     * @param Resource $source
     * @param Access $access
     */
    public function __construct(
        private readonly Resource $source,
        private readonly Access $access,
    ) {}

    /**
     * Get the resource of the rows that are not deleted
     *
     * @return Resource
     */
    public function source(): Resource
    {
        return $this->source;
    }

    /**
     * Get the resource without anything around it
     *
     * @return Resource
     */
    public function origin(): Resource
    {
        return $this->source->origin();
    }

    /**
     * Get the class of the entity
     *
     * @return class-string<Model>
     */
    public function entity(): string
    {
        return $this->source->entity();
    }

    /**
     * Create an empty entity
     *
     * @return Model
     */
    public function newEntity(): Model
    {
        return $this->source->newEntity();
    }

    /**
     * Get the deleted rows that the resource may show
     *
     * @return Builder
     */
    public function query(): Builder
    {
        return $this->source->query()->onlyTrashed();
    }

    /**
     * Get the name that abilities start with
     *
     * @return string
     */
    public function slug(): string
    {
        return $this->source->slug();
    }

    /**
     * Get the part of the address after the panel
     *
     * @return string
     */
    public function path(): string
    {
        return $this->source->path() . self::SUFFIX;
    }

    /**
     * Get the name that saved views and other settings are kept under
     *
     * @return string
     */
    public function storageKey(): string
    {
        return $this->source->storageKey() . self::SUFFIX;
    }

    /**
     * Get the name of many rows
     *
     * @return string
     */
    public function label(): string
    {
        return Words::of('Deleted :names', ['names' => Words::inside($this->source->label())]);
    }

    /**
     * Get the name of one row
     *
     * @return string
     */
    public function singular(): string
    {
        return $this->source->singular();
    }

    /**
     * Get the icon
     *
     * @return string
     */
    public function icon(): string
    {
        return 'trash';
    }

    /**
     * Get the column that names a row
     *
     * @return string|null
     */
    public function titleColumn(): ?string
    {
        return $this->source->titleColumn();
    }

    /**
     * Get the name of one row in the side panel
     *
     * @param Model $record
     * @return string
     */
    public function titleOf(Model $record): string
    {
        return $this->source->titleOf($record);
    }

    /**
     * Describe the grid, with the date of the deletion beside the name of each row
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        $grid = $this->source->getGrid();
        $deletedAt = (string) $this->newEntity()->getSoftDeleteColumn();
        $columns = $grid->getColumns();
        $column = $columns[$deletedAt] ?? DateColumn::make($deletedAt)->label('Deleted')->relative();
        unset($columns[$deletedAt]);
        $place = array_search($this->titleColumn(), array_keys($columns), true);
        $columns = array_values($columns);
        array_splice($columns, $place === false ? count($columns) : $place + 1, 0, [$column->sortable()->filterable()->hidden(false)]);

        return $grid
            ->columns($columns)
            ->views([])
            ->actions([RestoreAction::make(), ForceDeleteAction::make()])
            ->sort("-{$deletedAt}")
            ->importable(false)
            ->fullTextSearch(false)
            ->reorderable(false)
            ->emptyText(Words::of('There are no :names', ['names' => Words::inside($this->label())]));
    }

    /**
     * Determine if deleted rows let people do something, before the access rules are asked
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return match ($action) {
            'view' => $this->access->allows($this->source, 'restore') || $this->access->allows($this->source, 'forceDelete'),
            'export', 'restore', 'forceDelete', 'history' => $this->source->permits($action),
            default => false,
        };
    }

    /**
     * Determine if people can see and restore the deleted rows
     *
     * @return bool
     */
    public function keepsDeleted(): bool
    {
        return false;
    }
}
