<?php

namespace Doppar\Desk\Related;

use Closure;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Phaseolies\Database\Entity\Model;

class RelatedGrid
{
    use HasLabel;

    /**
     * @var class-string<Resource>|null
     */
    protected ?string $resource = null;

    protected ?Closure $grid = null;

    protected ?Closure $form = null;

    protected ?Closure $visible = null;

    protected ?Closure $picker = null;

    protected ?bool $attachable = null;

    protected ?bool $detachable = null;

    protected bool $readOnly = false;

    protected bool $copied = false;

    protected ?string $order = null;

    /**
     * @param string $name
     */
    final public function __construct(protected string $name) {}

    /**
     * Show the rows of a relation on the page of a row
     *
     * @param string $relation
     * @return static
     */
    public static function make(string $relation): static
    {
        return new static($relation);
    }

    /**
     * Set the resource that describes the rows, when the entity has more than one
     *
     * @param class-string<Resource> $resource
     * @return static
     */
    public function resource(string $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    /**
     * Change the grid of the resource for this place
     *
     * @param Closure(Grid): mixed $grid
     * @return static
     */
    public function grid(Closure $grid): static
    {
        $this->grid = $grid;

        return $this;
    }

    /**
     * Change the form of the resource for this place
     *
     * @param Closure(Form): mixed $form
     * @return static
     */
    public function form(Closure $form): static
    {
        $this->form = $form;

        return $this;
    }

    /**
     * Show the rows only on the pages of some rows
     *
     * @param Closure(Model): bool $visible
     * @return static
     */
    public function visible(Closure $visible): static
    {
        $this->visible = $visible;

        return $this;
    }

    /**
     * Let people add rows that exist already, and change the field that they pick them with
     *
     * @param bool|Closure(RelationField): mixed $attachable
     * @return static
     */
    public function attachable(bool|Closure $attachable = true): static
    {
        $this->attachable = $attachable !== false;
        $this->picker = $attachable instanceof Closure ? $attachable : null;

        return $this;
    }

    /**
     * Let people take a row out of the relation without deleting it
     *
     * @param bool $detachable
     * @return static
     */
    public function detachable(bool $detachable = true): static
    {
        $this->detachable = $detachable;

        return $this;
    }

    /**
     * Show the rows without a way to change them
     *
     * @param bool $readOnly
     * @return static
     */
    public function readOnly(bool $readOnly = true): static
    {
        $this->readOnly = $readOnly;

        return $this;
    }

    /**
     * Copy the rows too when the row they belong to is duplicated
     *
     * @param bool $copied
     * @return static
     */
    public function copied(bool $copied = true): static
    {
        $this->copied = $copied;

        return $this;
    }

    /**
     * Let people put the rows in an order of their own, which every row of the page above has for itself
     *
     * @param string $column
     * @return static
     */
    public function reorderable(string $column = 'position'): static
    {
        $this->order = $column;

        return $this;
    }

    /**
     * Get the resource that describes the rows
     *
     * @return class-string<Resource>|null
     */
    public function getResource(): ?string
    {
        return $this->resource;
    }

    /**
     * Determine if the rows show on the page of a row
     *
     * @param Model $record
     * @return bool
     */
    public function isVisibleFor(Model $record): bool
    {
        return $this->visible === null || ($this->visible)($record) === true;
    }

    /**
     * Determine if people may add rows that exist already
     *
     * @param bool $default
     * @return bool
     */
    public function isAttachable(bool $default): bool
    {
        return !$this->readOnly && ($this->attachable ?? $default);
    }

    /**
     * Determine if people may take rows out of the relation
     *
     * @param bool $default
     * @return bool
     */
    public function isDetachable(bool $default): bool
    {
        return !$this->readOnly && ($this->detachable ?? $default);
    }

    /**
     * Determine if the rows cannot be changed
     *
     * @return bool
     */
    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    /**
     * Determine if the rows are copied with the row they belong to
     *
     * @return bool
     */
    public function isCopied(): bool
    {
        return $this->copied;
    }

    /**
     * Get the column that holds the order, in the table of the rows or in the table between
     *
     * @return string|null
     */
    public function getOrder(): ?string
    {
        return $this->order;
    }

    /**
     * Run the callback that changes the grid
     *
     * @param Grid $grid
     * @return Grid
     */
    public function adjustGrid(Grid $grid): Grid
    {
        $changed = $this->grid === null ? $grid : ($this->grid)($grid);

        return $changed instanceof Grid ? $changed : $grid;
    }

    /**
     * Run the callback that changes the form
     *
     * @param Form $form
     * @return Form
     */
    public function adjustForm(Form $form): Form
    {
        $changed = $this->form === null ? $form : ($this->form)($form);

        return $changed instanceof Form ? $changed : $form;
    }

    /**
     * Run the callback that changes the field to pick rows with
     *
     * @param AttachField $field
     * @return AttachField
     */
    public function adjustPicker(AttachField $field): AttachField
    {
        if ($this->picker !== null) {
            ($this->picker)($field);
        }

        return $field;
    }
}
