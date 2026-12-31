<?php

namespace App\Models;

use Phaseolies\Database\Entity\Model;

class Tag extends Model
{
    protected $table = 'tags';

    protected $timeStamps = false;

    protected $creatable = ['name'];
}
