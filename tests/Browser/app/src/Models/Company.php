<?php

namespace App\Models;

use Phaseolies\Database\Entity\Model;

class Company extends Model
{
    protected $table = 'companies';

    protected $timeStamps = false;

    protected $creatable = ['name', 'slug'];
}
