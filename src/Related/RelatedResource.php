<?php

namespace Doppar\Desk\Related;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\Sequence;
use Doppar\Desk\History\Recorder;
use Doppar\Desk\Overview\Overview;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class RelatedResource extends Resource
{
    private const PER_PAGE = 10;

    private const CHUNK = 200;

    private readonly string $type;

    private readonly string $foreignKey;

    private readonly string $localKey;

    private ?bool $canChangeParent = null;

    /**
     * @var array<string, Sequence|null>
     */
    private array $sequences = [];

    /**
     * @param Resource $child
     * @param Resource $parent
     * @param Model $record
     * @param RelatedGrid $definition
     * @param Access $access
     */
    public function __construct(
        private readonly Resource $child,
        private readonly Resource $parent,
        private readonly Model $record,
        private readonly RelatedGrid $definition,
        private readonly Access $access,
    ) {
        $this->relation();
        $this->type = $record->getLastRelationType();
        $this->foreignKey = $record->getLastForeignKey();
        $this->localKey = $this->isPivot() ? $record->getKeyName() : $record->getLastLocalKey();

        if (!in_array($this->type, ['linkOne', 'linkMany', 'bindToMany'], true)) {
            throw new \LogicException("The relation \"{$definition->getName()}\" cannot be shown as a grid. It needs linkOne, linkMany or bindToMany.");
        }
    }

    /**
     * Get the resource that the page belongs to
     *
     * @return Resource
     */
    public function parent(): Resource
    {
        return $this->parent;
    }

    /**
     * Get the row that the page belongs to
     *
     * @return Model
     */
    public function parentRecord(): Model
    {
        return $this->record;
    }

    /**
     * Get the name of the relation
     *
     * @return string
     */
    public function name(): string
    {
        return $this->definition->getName();
    }

    /**
     * Get the resource without the relation around it
     *
     * @return Resource
     */
    public function origin(): Resource
    {
        return $this->child->origin();
    }

    /**
     * Get the name in the address, which holds the row and the relation as well
     *
     * @return string
     */
    public function path(): string
    {
        return "{$this->parent->slug()}:{$this->record->getKey()}:{$this->name()}";
    }

    /**
     * Get the name that saved views and other settings are kept under, the same for every row
     *
     * @return string
     */
    public function storageKey(): string
    {
        return "{$this->parent->slug()}.{$this->name()}";
    }

    /**
     * Get the class of the entity
     *
     * @return class-string<Model>
     */
    public function entity(): string
    {
        return $this->child->entity();
    }

    /**
     * Create an empty entity
     *
     * @return Model
     */
    public function newEntity(): Model
    {
        return $this->child->newEntity();
    }

    /**
     * Create an entity that belongs to the row
     *
     * @return Model
     */
    public function newRecord(): Model
    {
        $record = $this->child->newRecord();

        return $this->isPivot() ? $record : $this->pointAt($record, $this->record->{$this->localKey});
    }

    /**
     * Get the name that abilities start with
     *
     * @return string
     */
    public function slug(): string
    {
        return $this->child->slug();
    }

    /**
     * Get the name of many rows
     *
     * @return string
     */
    public function label(): string
    {
        return $this->definition->getLabel();
    }

    /**
     * Get the name of one row
     *
     * @return string
     */
    public function singular(): string
    {
        return $this->child->singular();
    }

    /**
     * Get the icon
     *
     * @return string
     */
    public function icon(): string
    {
        return $this->child->icon();
    }

    /**
     * Determine if people may start a new row from one that exists
     *
     * @return bool
     */
    public function isDuplicable(): bool
    {
        return $this->child->isDuplicable();
    }

    /**
     * Determine if the rows are copied with the row they belong to
     *
     * @return bool
     */
    public function isCopied(): bool
    {
        return $this->definition->isCopied();
    }

    /**
     * Get the column that names a row
     *
     * @return string|null
     */
    public function titleColumn(): ?string
    {
        return $this->child->titleColumn();
    }

    /**
     * Get the name of one row in the side panel
     *
     * @param Model $record
     * @return string
     */
    public function titleOf(Model $record): string
    {
        return $this->child->titleOf($record);
    }

    /**
     * Get the rows of the relation that the resource may show
     *
     * @return Builder
     */
    public function query(): Builder
    {
        return $this->child->query()->whereIn($this->keyName(), $this->linked());
    }

    /**
     * Get the rows that are not in the relation yet
     *
     * @return Builder
     */
    public function candidates(): Builder
    {
        return $this->child->records()->whereNotIn($this->keyName(), $this->linked());
    }

    /**
     * Describe the grid, without the column that would show the same row on every line
     *
     * @param Grid $grid
     * @return Grid
     */
    public function grid(Grid $grid): Grid
    {
        $grid = $this->child->grid($grid);
        $grid->perPage(min(self::PER_PAGE, $grid->getPerPage()))->fullTextSearch($grid->isFullText() && $grid->getSearchable() === []);

        if ($this->isPivot() || $this->definition->getOrder() !== null) {
            $grid->reorderable($this->definition->getOrder() ?? false, $this->isPivot() ? [] : $this->foreignKey);
        }

        foreach ($grid->getColumns() as $column) {
            if ($this->pointsBack($column)) {
                $column->hidden();
            }
        }

        if ($this->canDetach()) {
            $grid->actions([...array_values($grid->getActions()), $this->detachAction()]);
        }

        return $this->definition->adjustGrid($grid);
    }

    /**
     * Describe the form, without the field for the row that the page belongs to
     *
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        $form = $this->child->form($form);
        $conditions = $form->getDecidingFields();

        foreach ($form->getSections() as $section) {
            $fields = [];

            foreach ($section->getFields() as $field) {
                if (!$this->isParentField($field)) {
                    $fields[] = $field;
                } elseif (in_array($field->getName(), $conditions, true)) {
                    $fields[] = $field->locked()->default($this->record->{$this->localKey});
                }
            }

            $section->fields($fields);
        }

        if ($form->getModal() === null) {
            $form->modal('lg');
        }

        return $this->definition->adjustForm($form);
    }

    /**
     * Get the order of the rows, which the table between keeps when there is one
     *
     * @param Grid $grid
     * @return Sequence|null
     */
    public function sequence(Grid $grid): ?Sequence
    {
        $order = $grid->getOrder();

        if ($order === null || !$this->isPivot()) {
            return parent::sequence($grid);
        }

        $this->relation();

        return new Sequence($this->newEntity(), $order['column'], between: [
            'table' => (string) $this->record->getLastPivotTable(),
            'key' => (string) $this->record->getLastRelatedKey(),
            'scope' => [$this->foreignKey => $this->record->getKey()],
        ]);
    }

    /**
     * Get the order that is kept in the rows themselves
     *
     * @return Sequence|null
     */
    public function ownSequence(): ?Sequence
    {
        return $this->sequences['own'] ??= $this->isPivot() ? $this->child->ownSequence() : parent::ownSequence();
    }

    /**
     * Determine if the current user may move a row to another place
     *
     * @param Model $record
     * @return bool
     */
    public function mayMove(Model $record): bool
    {
        return $this->isPivot()
            ? !$this->definition->isReadOnly() && $this->canChangeParent()
            : $this->access->allows($this, 'update', $record);
    }

    /**
     * Describe the page that shows a row
     *
     * @param Overview $overview
     * @return Overview
     */
    public function overview(Overview $overview): Overview
    {
        return $this->child->overview($overview);
    }

    /**
     * Determine if the relation itself lets people do something, before the access rules are asked
     *
     * @param string $action
     * @return bool
     */
    public function permits(string $action): bool
    {
        return match (true) {
            in_array($action, ['view', 'export', 'history'], true) => true,
            $this->definition->isReadOnly() => false,
            $action === 'restore' => !$this->isFull(),
            $action === 'create' => !$this->isFull() && (!$this->isPivot() || $this->canChangeParent()),
            default => true,
        };
    }

    /**
     * Determine if the current user may add rows that exist already
     *
     * @return bool
     */
    public function canAttach(): bool
    {
        return $this->definition->isAttachable($this->isPivot()) && !$this->isFull() && $this->canChangeParent();
    }

    /**
     * Determine if the current user may take rows out of the relation
     *
     * @return bool
     */
    public function canDetach(): bool
    {
        return $this->definition->isDetachable($this->isPivot()) && $this->canChangeParent();
    }

    /**
     * Determine if the relation holds one row at most
     *
     * @return bool
     */
    public function isSingle(): bool
    {
        return $this->type === 'linkOne';
    }

    /**
     * Get the form to pick rows that exist already
     *
     * @return Form
     */
    public function picker(): Form
    {
        $title = $this->titleColumn() ?? throw new \LogicException('Set the title of ' . $this->origin()::class . ' to the column that names a row, so that people can pick one.');
        $name = $this->isSingle() ? $this->singular() : $this->label();

        return (new Form())->modal()->fields([
            $this->definition->adjustPicker(
                AttachField::make('rows')->from($this)->label($name)->placeholder(Words::of('Pick :name', ['name' => Words::inside($name)]))->title($title)->required()
            ),
        ]);
    }

    /**
     * Add rows that exist already
     *
     * @param mixed $input
     * @param int $limit
     * @return int
     * @throws InvalidForm
     */
    public function attach(mixed $input, int $limit): int
    {
        /** @var AttachField $field */
        $field = $this->picker()->getFields()['rows'];
        $keys = $field->read($input);
        $problem = match (true) {
            $keys === [] => Words::of('Pick at least one.'),
            count($keys) > $limit => Words::of('Pick :count at most.', ['count' => Words::number($limit)]),
            default => $field->problem($keys, $this->newEntity()),
        };

        if ($problem !== null) {
            throw new InvalidForm(['rows' => $problem]);
        }

        $records = array_values($this->candidates()->whereIn($this->keyName(), $keys)->get()->all());
        $ability = $this->isPivot() ? 'view' : 'update';

        if (!array_all($records, fn(Model $record): bool => $this->access->allows($this->child, $ability, $record))) {
            throw new InvalidForm(['rows' => Words::of('You do not have access to one of these rows.')]);
        }

        (new Database($this->record->getConnectionName()))->transaction(function () use ($records): void {
            $this->follow($records, true, fn(): bool => array_walk($records, $this->connect(...)));
        });

        return count($records);
    }

    /**
     * Add a saved row to the relation
     *
     * @param Model $record
     * @return void
     */
    public function link(Model $record): void
    {
        $this->follow([$record], true, fn() => $this->connect($record));
    }

    /**
     * Give the copy of the row what this relation holds, as far as the current user may do that
     *
     * @param self $target
     * @param \Closure(Model): Model $copy
     * @param \Closure(Model, Model): mixed $saved
     * @return void
     */
    public function copyTo(self $target, \Closure $copy, \Closure $saved): void
    {
        if (!$this->isPivot() && !$this->access->allows($this->child, 'create')) {
            return;
        }

        $query = $this->records()->select([$this->keyName()]);
        $this->sequence($this->getGrid())?->sort($query);
        $keys = array_map(static fn(Model $row): ?string => $row->getKey(), array_values($query->orderBy($this->keyName())->get()->all()));

        foreach (array_chunk($keys, self::CHUNK) as $some) {
            $rows = array_filter(
                array_values($this->child->records()->whereIn($this->keyName(), $some)->get()->all()),
                fn(Model $row): bool => $this->access->allows($this->child, 'view', $row)
            );

            usort($rows, static fn(Model $one, Model $other): int => array_search($one->getKey(), $some) <=> array_search($other->getKey(), $some));

            if ($this->isPivot()) {
                array_walk($rows, $target->connect(...));

                continue;
            }

            foreach ($rows as $row) {
                $new = $target->pointAt($copy($row), $target->record->{$target->localKey});
                app(Recorder::class)->follow($this->child, $new, function () use ($new, $row, $saved): void {
                    $this->save($new);
                    $saved($new, $row);
                }, 'Duplicate');
            }
        }
    }

    /**
     * Point a row and the row of the page at each other
     *
     * @param Model $record
     * @return void
     */
    private function connect(Model $record): void
    {
        if ($this->isPivot()) {
            $sequence = $this->sequences['rows'] ??= $this->sequence($this->getGrid());
            $this->relation()->link([$record->getKey()], $sequence === null ? [] : [$sequence->column() => $sequence->next($sequence->scopeOf($record))]);

            return;
        }

        $value = $this->record->{$this->localKey};

        if ((string) $record->{$this->foreignKey} !== (string) $value) {
            app(Recorder::class)->follow($this->child, $record, fn() => $this->save($this->pointAt($record, $value)), 'Attach');
        }
    }

    /**
     * Change which rows are in the relation, and keep it in the history of the row that the page belongs to
     *
     * @param list<Model> $records
     * @param bool $isAdded
     * @param \Closure(): mixed $change
     * @return void
     */
    private function follow(array $records, bool $isAdded, \Closure $change): void
    {
        $link = Recorder::link(Words::untranslated($this->label(...)), array_map($this->titleOf(...), $records), $isAdded);

        app(Recorder::class)->follow($this->parent, $this->record, $change, links: [$this->name() => $link]);
    }

    /**
     * Get the action that takes a row out of the relation
     *
     * @return Action
     */
    private function detachAction(): Action
    {
        $one = Words::inside($this->singular());
        $many = Words::inside($this->label());
        $owner = $this->parent->titleOf($this->record);

        return Action::make('detach-related')
            ->label('Detach')
            ->icon('unlink')
            ->ability($this->isPivot() ? 'view' : 'update')
            ->confirm(static fn(int $count): string => Words::count(
                $count,
                'Detach this :one from ":owner"? The :one itself is kept.',
                'Detach :count :many from ":owner"? They are not deleted.',
                ['one' => $one, 'many' => $many, 'owner' => $owner]
            ))
            ->using(function (Model $record): void {
                $this->follow([$record], false, fn() => $this->isPivot()
                    ? $this->relation()->unlink([$record->getKey()])
                    : $this->save($this->pointAt($record, null)));
            });
    }

    /**
     * Save a row that moved to another place
     *
     * @param Model $record
     * @return void
     */
    private function save(Model $record): void
    {
        app(Boundary::class)->claim($record, $this->child);
        $this->ownSequence()?->enter($record);

        if (!$record->save()) {
            throw new \RuntimeException(Words::of('This could not be saved.'));
        }
    }

    /**
     * Set the column that says which row a related row belongs to
     *
     * @param Model $record
     * @param mixed $value
     * @return Model
     */
    private function pointAt(Model $record, mixed $value): Model
    {
        if (!$record->isCreatable($this->foreignKey)) {
            throw new \LogicException("Add \"{$this->foreignKey}\" to the creatable attributes of " . $record::class . " to change the relation \"{$this->name()}\".");
        }

        $record->{$this->foreignKey} = $value;

        return $record;
    }

    /**
     * Get the keys of the rows in the relation
     *
     * @return Builder
     */
    private function linked(): Builder
    {
        return $this->relation()->withoutSoftDeleteScope()->select($this->keyName());
    }

    /**
     * Get the relation of the row
     *
     * @return Builder
     */
    private function relation(): Builder
    {
        $name = $this->name();
        $relation = method_exists($this->record, $name) ? $this->record->{$name}() : null;

        return $relation instanceof Builder ? $relation : throw new \LogicException($this->record::class . " has no relation \"{$name}\".");
    }

    /**
     * Get the name of the primary key
     *
     * @return string
     */
    private function keyName(): string
    {
        return $this->newEntity()->getKeyName();
    }

    /**
     * Determine if a table between the two entities holds the relation
     *
     * @return bool
     */
    private function isPivot(): bool
    {
        return $this->type === 'bindToMany';
    }

    /**
     * Determine if the relation has no room for another row
     *
     * @return bool
     */
    private function isFull(): bool
    {
        return $this->isSingle() && $this->linked()->exists();
    }

    /**
     * Determine if the current user may change the row that the page belongs to
     *
     * @return bool
     */
    private function canChangeParent(): bool
    {
        return $this->canChangeParent ??= $this->access->allows($this->parent, 'update', $this->record);
    }

    /**
     * Determine if a column shows the row that the page belongs to
     *
     * @param Column $column
     * @return bool
     */
    private function pointsBack(Column $column): bool
    {
        return $column->relation() !== null && $this->isInverse($column->relation());
    }

    /**
     * Determine if a field sets the row that the page belongs to
     *
     * @param Field $field
     * @return bool
     */
    private function isParentField(Field $field): bool
    {
        return !$this->isPivot() && ($field->getName() === $this->foreignKey || ($field instanceof RelationField && $this->isInverse($field->getName())));
    }

    /**
     * Determine if a relation of the related rows leads back to the row
     *
     * @param string $name
     * @return bool
     */
    private function isInverse(string $name): bool
    {
        $entity = $this->newEntity();

        if ($this->isPivot() || str_contains($name, '.') || !method_exists($entity, $name)) {
            return false;
        }

        $entity->{$name}();

        return $entity->getLastRelationType() === 'bindTo'
            && $entity->getLastLocalKey() === $this->foreignKey
            && is_a($this->record, $entity->getLastRelatedModel());
    }
}
