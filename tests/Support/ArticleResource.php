<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\DateField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\CountColumn;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Grid\Columns\NumberColumn;
use Doppar\Desk\Grid\Columns\TagsColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\View;
use Doppar\Desk\Resource;

class ArticleResource extends Resource
{
    protected string $entity = Article::class;

    protected ?string $title = 'title';

    public function grid(Grid $grid): Grid
    {
        return $grid
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('title')->searchable()->sortable()->filterable()->editable('required|min:3'),
                TextColumn::make('author.name')->searchable()->sortable()->filterable(),
                TagsColumn::make('labels.name')->searchable()->label('Labels')->filterable(),
                BadgeColumn::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success'])->sortable()->filterable()->editable(),
                NumberColumn::make('views')->sortable()->filterable(),
                CountColumn::make('labels')->sortable()->hidden(),
                DateColumn::make('created_at')->sortable()->filterable(),
            ])
            ->views([
                View::make('Drafts')->filter('status:draft'),
            ])
            ->actions([
                Action::make('publish')->using(function (Article $article): void {
                    $article->status = 1;
                    $article->save();
                }),
                Action::make('break')->using(function (Article $article): void {
                    $article->title = 'Broken';
                    $article->save();

                    throw new \RuntimeException('It does not work.');
                }),
                DeleteAction::make(),
            ]);
    }

    public function form(Form $form): Form
    {
        return $form->fields([
            TextField::make('title')->required()->rules('min:3')->max(60)->unique(),
            SelectField::make('status')->options([1 => 'Active', 0 => 'Draft'])->required()->default(0),
            NumberField::make('views')->between(0)->when('status', 1),
            DateField::make('created_at')->label('Published')->withTime(),
            RelationField::make('author'),
            RelationField::make('labels'),
        ]);
    }
}
