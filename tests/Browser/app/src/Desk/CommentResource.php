<?php

namespace App\Desk;

use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use App\Models\Comment;

class CommentResource extends Resource
{
    protected string $entity = Comment::class;

    protected ?string $title = 'body';

    protected ?string $team = 'post.company';

    public function grid(Grid $grid): Grid
    {
        return $grid->columns([TextColumn::make('body')->searchable()->filterable(), TextColumn::make('post.title')->filterable()])->actions([DeleteAction::make()]);
    }

    public function form(Form $form): Form
    {
        return $form->modal()->fields([RelationField::make('post')->title('title')->required(), TextField::make('body')->required()]);
    }
}
