<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Related\RelatedGrid;

class JournalResource extends ArticleResource
{
    /**
     * @var list<RelatedGrid>
     */
    public static array $related = [];

    protected ?string $slug = 'journal';

    public function related(): array
    {
        return self::$related;
    }
}
