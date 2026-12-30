<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Resource;

class AuthorResource extends Resource
{
    /**
     * @var list<RelatedGrid>
     */
    public static array $related = [];

    protected string $entity = Author::class;

    protected ?string $title = 'name';

    public function grid(Grid $grid): Grid
    {
        return $grid->columns([TextColumn::make('id'), TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->modal()->fields([TextField::make('name')->required()]);
    }

    public function related(): array
    {
        return self::$related;
    }
}
