<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;

class LabelResource extends Resource
{
    protected string $entity = Label::class;

    protected ?string $title = 'name';

    protected bool $menu = false;

    public function grid(Grid $grid): Grid
    {
        return $grid->columns([TextColumn::make('id'), TextColumn::make('name')->searchable()]);
    }

    public function form(Form $form): Form
    {
        return $form->fields([TextField::make('name')->required()]);
    }
}
