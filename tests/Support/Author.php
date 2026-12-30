<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\LinkMany;

class Author extends Model
{
    protected $table = 'authors';

    protected $timeStamps = false;

    protected $creatable = ['name'];

    public function articles(): LinkMany
    {
        return $this->linkMany(Article::class, 'author_id', 'id');
    }
}
