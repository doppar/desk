<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Compass\Attributes\Indexed;
use Doppar\Compass\Concerns\Searchable;

#[Indexed('title')]
#[Indexed('author_id', searchable: false, filterable: true)]
class FoundArticle extends Article
{
    use Searchable;
}
