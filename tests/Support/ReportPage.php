<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Page;
use Doppar\Desk\Pages\PageGrid;
use Doppar\Desk\Widgets\NumberWidget;

class ReportPage extends Page
{
    protected ?string $description = 'How the articles do.';

    protected int $order = -1;

    public function widgets(): array
    {
        return [
            NumberWidget::make('Articles')->of(ArticleResource::class)->over('created_at'),
            NumberWidget::make('Servers')->using(static fn(): int => 3)->remember(60),
        ];
    }

    public function grids(): array
    {
        return [
            PageGrid::make(ArticleResource::class),
            PageGrid::make(ArticleResource::class)->label('Popular ones')->filter('views:>100')->sort('-views'),
        ];
    }
}
