<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Grid\Grid;

class SearchableAuthorResource extends AuthorResource
{
    public function grid(Grid $grid): Grid
    {
        return parent::grid($grid)->quickSearch(['name']);
    }
}
