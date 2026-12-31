<?php

namespace App\Models;

use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;

class Comment extends Model
{
    protected $table = 'comments';

    protected $timeStamps = false;

    protected $creatable = ['post_id', 'body'];

    public function post(): BindTo
    {
        return $this->bindTo(Post::class, 'id', 'post_id');
    }
}
