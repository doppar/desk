<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Form;

class PictureResource extends ArticleResource
{
    protected ?string $slug = 'pictures';

    public function form(Form $form): Form
    {
        return $form->fields([
            ImageField::make('title')->disk('local')->directory('articles'),
            NumberField::make('views')->locked(),
        ]);
    }
}
