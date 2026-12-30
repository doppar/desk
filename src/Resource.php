<?php

namespace Doppar\Desk;

use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Support\Text;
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
     * Get the query that every grid, count and action of the resource starts from
     *
     * @return Builder
     */
    public function query(): Builder
    {
        return $this->newEntity()->newQuery();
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
        return $this->slug ?? Text::slug($this->label());
    }

    /**
     * Get the name of many rows
     *
     * @return string
     */
    public function label(): string
    {
        return $this->label ?? Text::plural($this->singular());
    }

    /**
     * Get the name of one row
     *
     * @return string
     */
    public function singular(): string
    {
        return $this->singular ?? Text::headline(class_basename($this->entity));
    }

    /**
     * Get the line under the heading of the page
     *
     * @return string|null
     */
    public function description(): ?string
    {
        return $this->description;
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
     * Get the finished grid
     *
     * @return Grid
     */
    final public function getGrid(): Grid
    {
        return $this->grid(new Grid());
    }

    /**
     * Get the finished form
     *
     * @return Form
     */
    final public function getForm(): Form
    {
        $form = $this->form(new Form());

        foreach ($form->getFields() as $field) {
            if ($field instanceof RelationField) {
                $field->of($this->newEntity());
            }
        }

        return $form;
    }
}
