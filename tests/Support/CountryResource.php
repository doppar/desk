<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\CountColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Resource;

class CountryResource extends Resource
{
    protected string $entity = Country::class;

    protected ?string $title = 'name';

    protected bool $shared = true;

    public function grid(Grid $grid): Grid
    {
        return $grid->columns([TextColumn::make('name')->searchable(), CountColumn::make('projects')->sortable()])->actions([DeleteAction::make()]);
    }

    public function form(Form $form): Form
    {
        return $form->fields([TextField::make('name')->required()]);
    }

    public function related(): array
    {
        return [RelatedGrid::make('projects')];
    }
}
