<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Grid\Grid;

class FoundProjectResource extends ProjectResource
{
    protected string $entity = FoundProject::class;

    public function grid(Grid $grid): Grid
    {
        return parent::grid($grid)->fullTextSearch();
    }
}
