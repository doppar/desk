<?php

namespace App\Desk;

use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\CountColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use App\Models\Category;

class CategoryResource extends Resource
{
    protected string $entity = Category::class;

    protected ?string $title = 'name';

    protected ?string $group = 'Content';

    protected string $icon = 'folder';

    public function grid(Grid $grid): Grid
    {
        return $grid
            ->columns([
                TextColumn::make('name')->sortable()->searchable()->filterable(),
                BadgeColumn::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success', 0 => 'neutral'])->sortable()->filterable(),
                CountColumn::make('posts')->sortable(),
            ])
            ->actions([DeleteAction::make()])
            ->reorderable('position');
    }

    public function form(Form $form): Form
    {
        return $form->modal()->fields([
            TextField::make('name')->required()->unique(),
            ToggleField::make('status')->label('Active')->default(true),
        ]);
    }
}
