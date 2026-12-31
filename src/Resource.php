<?php

namespace Doppar\Desk;

use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\Sequence;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\History\History;
use Doppar\Desk\Meaning\Meaning;
use Doppar\Desk\Overview\Overview;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

abstract class Resource
{
    /**
     * @var class-string<Model>
     */
    protected string $entity;

    protected ?string $slug = null;

    protected ?string $label = null;

    protected ?string $singular = null;

    protected ?string $description = null;

    protected ?string $group = null;

    protected string $icon = 'table';

    protected ?string $title = null;

    protected int $order = 0;

    protected bool $menu = true;

    protected bool $duplicable = true;

    protected ?string $team = null;

    protected bool $shared = false;

    /**
     * Describe the grid of the resource
     *
     * @param Grid $grid
     * @return Grid
     */
    abstract public function grid(Grid $grid): Grid;

    /**
     * Describe the form that creates and changes a row
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        return $form;
    }

    /**
     * Describe the page that shows a row, which follows the form and the grid otherwise
     *
     * @param Overview $overview
     * @return Overview
     */
    public function overview(Overview $overview): Overview
    {
        return $overview;
    }

    /**
     * List the relations whose rows show on the page of a row
     *
     * @return list<RelatedGrid>
     */
    public function related(): array
    {
        return [];
    }

    /**
     * Describe what is kept of the changes that people make
     *
     * @param History $history
     * @return History
     */
    public function history(History $history): History
    {
        return $history;
    }

    /**
     * Get the query that every grid, count and action of the resource starts from
     *
     * @return Builder
     */
    public function query(): Builder
    {
        return $this->newEntity()->newQuery();
    }

    /**
     * Get the query of the resource with only the rows that the company that is open may see
     *
     * @return Builder
     */
    final public function records(): Builder
    {
        return app(Boundary::class)->limit($this->query(), $this);
    }

    /**
     * Determine if every company sees the same rows
     *
     * @return bool
     */
    public function isShared(): bool
    {
        return $this->shared;
    }

    /**
     * Get the relations from a row to its company, such as "company" or "post.company"
     *
     * @return string|null
     */
    public function teamPath(): ?string
    {
        return $this->team;
    }

    /**
     * Create an empty entity
     *
     * @return Model
     */
    public function newEntity(): Model
    {
        return new $this->entity();
    }

    /**
     * Create the entity that a form fills in for a new row
     *
     * @return Model
     */
    public function newRecord(): Model
    {
        return $this->newEntity();
    }

    /**
     * Get the class of the entity
     *
     * @return class-string<Model>
     */
    public function entity(): string
    {
        return $this->entity;
    }

    /**
     * Get the name in the address
     *
     * @return string
     */
    public function slug(): string
    {
        return $this->slug ?? Text::slug(Words::untranslated($this->label(...)));
    }

    /**
     * Get the resource without a relation around it
     *
     * @return Resource
     */
    public function origin(): Resource
    {
        return $this;
    }

    /**
     * Get the part of the address after the panel
     *
     * @return string
     */
    public function path(): string
    {
        return $this->slug();
    }

    /**
     * Get the name that saved views and other settings are kept under
     *
     * @return string
     */
    public function storageKey(): string
    {
        return $this->slug();
    }

    /**
     * Determine if the resource itself lets people do something, before the access rules are asked
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return true;
    }

    /**
     * List what a role can allow besides seeing the rows, with the text to show for each
     *
     * @return array<string, string>
     */
    public function abilities(): array
    {
        $grid = $this->getGrid();
        $hasForm = !$this->getForm()->isEmpty();
        $isEditable = array_any($grid->getColumns(), static fn(Column $column): bool => $column->isEditable());
        $abilities = [
            ...($hasForm ? ['create' => Words::of('Create')] : []),
            ...($hasForm || $isEditable || $this->related() !== [] ? ['update' => Words::of('Edit')] : []),
            ...($grid->isExportable() ? ['export' => Words::of('Export')] : []),
            ...($hasForm && $grid->isImportable() ? ['import' => Words::of('Import')] : []),
        ];

        foreach ($grid->getActions() as $action) {
            $abilities[$action->getAbility()] ??= $action->getAbility() === 'update' ? Words::of('Edit') : Words::of(Text::headline($action->getAbility()));
        }

        return $abilities + ($this->keepsDeleted() ? ['restore' => Words::of('Restore'), 'forceDelete' => Words::of('Delete forever')] : []) + $this->historyAbilities();
    }

    /**
     * List what a role can allow with the history of the rows
     *
     * @return array<string, string>
     */
    final protected function historyAbilities(): array
    {
        $history = $this->getHistory();

        return match (true) {
            !$history->isEnabled() || !app(ChangeLog::class)->isOn() => [],
            $history->isUndoable() => ['history' => Words::of('See history'), 'undo' => Words::of('Undo changes')],
            default => ['history' => Words::of('See history')],
        };
    }

    /**
     * Get ready to show some rows, before their columns are asked one by one
     *
     * @param list<Model> $records
     * @return void
     */
    public function prepare(array $records): void {}

    /**
     * Determine if people can see and restore the deleted rows
     *
     * @return bool
     */
    public function keepsDeleted(): bool
    {
        return $this->newEntity()->usesSoftDeletes() && $this->getGrid()->isRestorable();
    }

    /**
     * Determine if the menu lists the resource
     *
     * @return bool
     */
    public function isInMenu(): bool
    {
        return $this->menu;
    }

    /**
     * Determine if people may start a new row from one that exists
     *
     * @return bool
     */
    public function isDuplicable(): bool
    {
        return $this->duplicable;
    }

    /**
     * Get the column that names a row
     *
     * @return string|null
     */
    public function titleColumn(): ?string
    {
        return $this->title;
    }

    /**
     * Get the name of many rows
     *
     * @return string
     */
    public function label(): string
    {
        return Words::of($this->label ?? Text::plural(Words::untranslated($this->singular(...))));
    }

    /**
     * Get the name of one row
     *
     * @return string
     */
    public function singular(): string
    {
        return Words::of($this->singular ?? Text::headline(class_basename($this->entity)));
    }

    /**
     * Get the line under the heading of the page
     *
     * @return string|null
     */
    public function description(): ?string
    {
        return $this->description === null ? null : Words::of($this->description);
    }

    /**
     * Get the heading of the menu that lists the resource
     *
     * @return string|null
     */
    public function group(): ?string
    {
        return $this->group;
    }

    /**
     * Get the icon
     *
     * @return string
     */
    public function icon(): string
    {
        return $this->icon;
    }

    /**
     * Get the place in the menu
     *
     * @return int
     */
    public function order(): int
    {
        return $this->order;
    }

    /**
     * Get the name of one row in the side panel
     *
     * @param Model $record
     * @return string
     */
    public function titleOf(Model $record): string
    {
        $title = $this->title === null ? '' : Text::plain($record->{$this->title});

        return $title !== '' ? $title : "{$this->singular()} {$record->getKey()}";
    }

    /**
     * Get the line under the name of a row in the search
     *
     * @param Model $record
     * @return string
     */
    public function detailOf(Model $record): string
    {
        return ($this->getGrid()->getColumns()[$this->title ?? ''] ?? null)?->describe($record) ?? '';
    }

    /**
     * Get the order that people gave the rows of a grid
     *
     * @param Grid $grid
     * @return Sequence|null
     */
    public function sequence(Grid $grid): ?Sequence
    {
        $order = $grid->getOrder();

        return $order === null
            ? null
            : new Sequence($this->newEntity(), $order['column'], app(Boundary::class)->orderWithin($this->newEntity(), $this, $order['within']));
    }

    /**
     * Get the order that is kept in the rows themselves
     *
     * @return Sequence|null
     */
    public function ownSequence(): ?Sequence
    {
        return $this->sequence($this->getGrid());
    }

    /**
     * Get the finished grid
     *
     * @return Grid
     */
    final public function getGrid(): Grid
    {
        $grid = $this->grid(new Grid());

        foreach ($grid->getActions() as $action) {
            if ($action instanceof DeleteAction) {
                $action->recoverable($grid->isRestorable() && $this->newEntity()->usesSoftDeletes());
            }
        }

        return $grid->meaningFilter(app(Meaning::class)->filterOf($this, $grid));
    }

    /**
     * Get what is kept of the changes
     *
     * @return History
     */
    final public function getHistory(): History
    {
        return $this->history(new History());
    }

    /**
     * Get the finished overview
     *
     * @return Overview
     */
    final public function getOverview(): Overview
    {
        $overview = $this->overview(new Overview());

        foreach ($overview->getEntries() as $entry) {
            if ($entry instanceof RelationField) {
                $entry->of($this->newEntity());
            }
        }

        return $overview;
    }

    /**
     * Get the finished form
     *
     * @return Form
     */
    final public function getForm(): Form
    {
        $form = $this->form(new Form());
        $boundary = app(Boundary::class);
        $form->without(array_filter([$boundary->columnOf($this->newEntity(), $this), $boundary->relationOf($this->newEntity(), $this)]));

        foreach ($form->getFields() as $field) {
            if ($field instanceof RelationField) {
                $field->of($this->newEntity());
            }
        }

        return $form;
    }
}
