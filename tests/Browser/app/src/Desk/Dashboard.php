<?php

namespace App\Desk;

use Doppar\Desk\Dashboard as DeskDashboard;
use Doppar\Desk\Widgets\ChartWidget;
use Doppar\Desk\Widgets\NumberWidget;
use Doppar\Desk\Widgets\RowsWidget;

class Dashboard extends DeskDashboard
{
    public function widgets(): array
    {
        return [
            NumberWidget::make('New posts')->of(PostResource::class)->over('created_at'),
            ChartWidget::make('Posts by category')->of(PostResource::class)->by('category.name'),
            RowsWidget::make('Latest posts')->of(PostResource::class)->columns(['title', 'status']),
        ];
    }
}
