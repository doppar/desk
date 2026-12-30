<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\MarkdownField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Form;
use Phaseolies\Database\Entity\Builder;

class StoryResource extends ArticleResource
{
    protected ?string $slug = 'stories';

    public function form(Form $form): Form
    {
        return $form->fields([
            ImageField::make('title')->directory('articles'),
            RichTextField::make('status')->images('articles'),
            MarkdownField::make('preview')->notSaved(),
        ]);
    }

    public function query(): Builder
    {
        return parent::query()->where('id', '!=', 4);
    }
}
