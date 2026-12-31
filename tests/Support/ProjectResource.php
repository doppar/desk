<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\CountColumn;
use Doppar\Desk\Grid\Columns\NumberColumn;
use Doppar\Desk\Grid\Columns\TagsColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Resource;
use Phaseolies\Database\Entity\Builder;

class ProjectResource extends Resource
{
    public static bool $isOpen = false;

    protected string $entity = Project::class;

    protected ?string $title = 'name';

    public function query(): Builder
    {
        return self::$isOpen ? parent::query()->where('budget', '>', 5)->orWhere('budget', '<', 5000) : parent::query();
    }

    public function grid(Grid $grid): Grid
    {
        return $grid
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->filterable()->editable('required'),
                TextColumn::make('company.name')->filterable(),
                TextColumn::make('country.name')->filterable(),
                TextColumn::make('owner.name')->filterable()->searchable(),
                TextColumn::make('parent.name')->filterable()->sortable()->searchable(),
                TagsColumn::make('partners.name')->filterable()->searchable(),
                CountColumn::make('partners')->sortable(),
                CountColumn::make('tasks')->sortable(),
                NumberColumn::make('budget')->sum()->filterable(),
            ])
            ->reorderable('position')
            ->searchByMeaning(['name', 'company.name', 'country.name', 'owner.name', 'parent.name', 'partners.name'])
            ->actions([DeleteAction::make()]);
    }

    public function form(Form $form): Form
    {
        return $form->fields([
            TextField::make('name')->required()->unique(),
            RelationField::make('company'),
            RelationField::make('country'),
            RelationField::make('owner'),
            RelationField::make('parent'),
            RelationField::make('partners'),
            NumberField::make('budget'),
        ]);
    }

    public function related(): array
    {
        return [RelatedGrid::make('tasks'), RelatedGrid::make('partners')];
    }
}
