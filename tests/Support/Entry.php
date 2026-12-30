<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Attributes\SoftDeletes;

#[SoftDeletes]
class Entry extends Article
{
}
