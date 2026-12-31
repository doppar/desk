<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;

class Country extends Model
{
    protected $table = 'countries';

    protected $timeStamps = false;

    protected $creatable = ['name'];

    public function projects()
    {
        return $this->linkMany(Project::class, 'country_id', 'id');
    }
}
