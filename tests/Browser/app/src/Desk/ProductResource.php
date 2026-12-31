<?php

namespace App\Desk;

use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\RepeaterField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Step;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\NumberColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use App\Models\Product;

class ProductResource extends Resource
{
    protected string $entity = Product::class;

    protected ?string $title = 'name';

    protected string $icon = 'box';

    public function grid(Grid $grid): Grid
    {
        return $grid
            ->columns([
                TextColumn::make('name')->sortable()->searchable()->filterable(),
                NumberColumn::make('price')->money()->sum()->sortable()->filterable(),
                NumberColumn::make('stock')->sum()->sortable()->filterable(),
                BadgeColumn::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success', 0 => 'neutral'])->filterable(),
            ])
            ->actions([DeleteAction::make()])
            ->sort('name');
    }

    public function form(Form $form): Form
    {
        return $form->steps([
            Step::make('Product')->fields([
                TextField::make('name')->required()->unique(),
                RepeaterField::make('sizes')->fields([TextField::make('name')->half(), NumberField::make('amount')->half()]),
            ]),
            Step::make('Price and stock')->fields([
                NumberField::make('price')->money()->between(0)->required()->half(),
                NumberField::make('stock')->between(0)->required()->half(),
            ]),
            Step::make('Publish')->fields([
                SelectField::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success', 0 => 'neutral'])->inline()->required()->default(0),
            ]),
        ])->review();
    }
}
