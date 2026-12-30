<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Relations\LinkMany;

class Writer extends Author
{
    public function entries(): LinkMany
    {
        return $this->linkMany(Entry::class, 'author_id', 'id');
    }
}
