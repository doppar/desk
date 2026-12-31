<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Attributes\SoftDeletes;

#[SoftDeletes]
class JournaledEntry extends Entry
{
    protected $creatable = ['title', 'status', 'views', 'author_id', 'created_at', 'secret', 'body'];
}
