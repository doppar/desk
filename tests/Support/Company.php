<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;

class Company extends Model
{
    protected $table = 'companies';

    protected $timeStamps = false;

    protected $creatable = ['name', 'slug'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function projects()
    {
        return $this->linkMany(Project::class, 'company_id', 'id');
    }
}
