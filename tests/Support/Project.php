<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;

class Project extends Model
{
    protected $table = 'projects';

    protected $timeStamps = false;

    protected $creatable = ['company_id', 'country_id', 'parent_id', 'owner_id', 'name', 'budget', 'position'];

    public function company()
    {
        return $this->bindTo(Company::class, 'id', 'company_id');
    }

    public function country()
    {
        return $this->bindTo(Country::class, 'id', 'country_id');
    }

    public function parent()
    {
        return $this->bindTo(Project::class, 'id', 'parent_id');
    }

    public function owner()
    {
        return $this->bindTo(Member::class, 'id', 'owner_id');
    }

    public function tasks()
    {
        return $this->linkMany(Task::class, 'project_id', 'id');
    }

    public function partners()
    {
        return $this->bindToMany(Project::class, 'project_id', 'partner_id', 'project_partner');
    }
}
