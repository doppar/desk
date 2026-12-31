<?php

namespace App\Desk;

use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use App\Models\Tag;

class TagResource extends Resource
{
    protected string $entity = Tag::class;

    protected ?string $title = 'name';

    protected bool $shared = true;

    public function grid(Grid $grid): Grid
    {
        return $grid->columns([TextColumn::make('name')->sortable()->searchable()->filterable()])->actions([DeleteAction::make()]);
    }

    public function form(Form $form): Form
    {
        return $form->modal()->fields([TextField::make('name')->required()]);
    }
}
