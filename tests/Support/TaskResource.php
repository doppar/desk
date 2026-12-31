<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;

class TaskResource extends Resource
{
    protected string $entity = Task::class;

    protected ?string $title = 'title';

    protected ?string $team = 'project.company';

    public function grid(Grid $grid): Grid
    {
        return $grid->columns([
            TextColumn::make('title')->searchable()->filterable(),
            TextColumn::make('project.name')->filterable(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->fields([TextField::make('title')->required(), RelationField::make('project')]);
    }
}
