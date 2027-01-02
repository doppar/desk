<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Grid\Grid;
use Phaseolies\Database\Entity\Builder;

class FoundResource extends ArticleResource
{
    public static ?\Closure $change = null;

    public static ?\Closure $limit = null;

    protected string $entity = FoundArticle::class;

    public function slug(): string
    {
        return 'articles';
    }

    public function query(): Builder
    {
        return self::$limit === null ? parent::query() : (self::$limit)(parent::query());
    }

    public function grid(Grid $grid): Grid
    {
        $grid = parent::grid($grid)->fullTextSearch();

        return self::$change === null ? $grid : (self::$change)($grid);
    }
}
