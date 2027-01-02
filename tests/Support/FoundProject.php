<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Compass\Attributes\Indexed;
use Doppar\Compass\Concerns\Searchable;

#[Indexed('name')]
#[Indexed('company_id', searchable: false, filterable: true)]
class FoundProject extends Project
{
    use Searchable;
}
