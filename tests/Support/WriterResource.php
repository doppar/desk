<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Related\RelatedGrid;

class WriterResource extends AuthorResource
{
    public static bool $isReadOnly = false;

    protected string $entity = Writer::class;

    public function related(): array
    {
        return [self::$isReadOnly ? RelatedGrid::make('entries')->readOnly() : RelatedGrid::make('entries')];
    }
}
