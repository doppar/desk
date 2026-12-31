<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Grid\Grid;
use Phaseolies\Database\Entity\Builder;

class MeantResource extends ArticleResource
{
    protected ?string $slug = 'meant';

    /**
     * @var list<string>
     */
    public static array $columns = ['title', 'author.name', 'labels.name'];

    public static string $name = 'about';

    public static ?int $from = null;

    public function query(): Builder
    {
        return self::$from === null ? parent::query() : parent::query()->where('id', '>=', self::$from);
    }

    public function grid(Grid $grid): Grid
    {
        return parent::grid($grid)->searchByMeaning(self::$columns, self::$name);
    }
}
