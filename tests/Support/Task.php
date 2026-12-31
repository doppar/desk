<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;

class Task extends Model
{
    protected $table = 'tasks';

    protected $timeStamps = false;

    protected $creatable = ['project_id', 'title'];

    public function project()
    {
        return $this->bindTo(Project::class, 'id', 'project_id');
    }
}
