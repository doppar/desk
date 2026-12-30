<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Grid\Grid;

class EntryResource extends ArticleResource
{
    public static ?bool $isRestorable = null;

    protected string $entity = Entry::class;

    public function grid(Grid $grid): Grid
    {
        $grid = parent::grid($grid);

        return self::$isRestorable === null ? $grid : $grid->restorable(self::$isRestorable);
    }
}
