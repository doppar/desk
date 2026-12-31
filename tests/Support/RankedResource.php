<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\View;
use Doppar\Desk\Related\RelatedGrid;

class RankedResource extends ArticleResource
{
    /**
     * @var list<RelatedGrid>
     */
    public static array $related = [];

    /**
     * @var string|list<string>
     */
    public static string|array $within = [];

    protected ?string $slug = 'ranked';

    public function grid(Grid $grid): Grid
    {
        return parent::grid($grid)
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('title')->searchable()->filterable()->sortable(),
                TextColumn::make('author_id')->editable(),
            ])
            ->views([View::make('Newest')->filter('title:Row')->sort('-id')])
            ->sort('-id')
            ->perPage(3)
            ->reorderable('views', self::$within);
    }

    public function related(): array
    {
        return self::$related;
    }
}
