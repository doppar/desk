<?php

namespace Doppar\Desk\Teams;

use Phaseolies\Database\Entity\Model;

class TeamAssignment extends Model
{
    protected $table = 'desk_team_role';

    /**
     * @var list<string>
     */
    protected $creatable = ['team_id', 'user_id', 'role_id'];
}
