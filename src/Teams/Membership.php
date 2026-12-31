<?php

namespace Doppar\Desk\Teams;

use Phaseolies\Database\Entity\Model;

class Membership extends Model
{
    protected $table = 'desk_team_user';

    /**
     * @var list<string>
     */
    protected $creatable = ['team_id', 'user_id'];
}
