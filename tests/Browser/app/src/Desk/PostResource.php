<?php

namespace App\Desk;

use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Section;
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
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Resource;
use App\Models\Post;

class PostResource extends Resource
{
    protected string $entity = Post::class;

    protected ?string $title = 'title';

    protected ?string $group = 'Content';

    protected string $icon = 'file';

    public function grid(Grid $grid): Grid
    {
        return $grid
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('title')->sortable()->searchable()->filterable()->editable('required|min:3'),
                BadgeColumn::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success', 0 => 'neutral'])->sortable()->filterable()->editable(),
                TextColumn::make('category.name')->sortable()->searchable()->filterable(),
                TextColumn::make('user.name')->label('Author')->sortable()->filterable(),
                TagsColumn::make('tags.name')->filterable(),
                CountColumn::make('comments')->sortable()->hidden(),
                NumberColumn::make('views')->sum()->sortable()->filterable(),
                DateColumn::make('created_at')->label('Created')->sortable()->filterable(),
            ])
            ->views([
                View::make('Active')->filter('status:active'),
                View::make('Drafts')->filter('status:draft'),
            ])
            ->actions([
                Action::make('activate')->visible(fn(Post $post): bool => !$post->status)->using(fn(Post $post) => $post->update(['status' => 1])),
                Action::make('hide')->visible(fn(Post $post): bool => (bool) $post->status)->confirm('Hide this from the site?')->using(fn(Post $post) => $post->update(['status' => 0])),
                DeleteAction::make(),
            ])
            ->sort('-id');
    }

    public function form(Form $form): Form
    {
        return $form->sections([
            Section::make('Content')->fields([
                TextField::make('title')->required()->rules('min:3')->max(255),
                RichTextField::make('body')->label('Text')->images('posts'),
                RelationField::make('tags')->title('name'),
            ]),
            Section::make('Publishing')->aside()->fields([
                ImageField::make('image')->directory('posts'),
                SelectField::make('status')->options([1 => 'Active', 0 => 'Draft'])->colors([1 => 'success', 0 => 'neutral'])->inline()->required()->default(0),
                RelationField::make('category')->title('name')->required(),
                RelationField::make('user')->label('Author')->title('name')->default(fn() => auth()->id()),
            ]),
        ]);
    }

    public function related(): array
    {
        return [RelatedGrid::make('comments'), RelatedGrid::make('tags')];
    }
}
