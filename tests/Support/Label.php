<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;

class Label extends Model
{
    protected $table = 'labels';

    protected $timeStamps = false;

    protected $creatable = ['name'];
}
