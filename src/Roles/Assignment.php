<?php

namespace Doppar\Desk\Roles;

use Phaseolies\Database\Entity\Model;

class Assignment extends Model
{
    protected $table = 'desk_role_user';

    /**
     * @var list<string>
     */
    protected $creatable = ['role_id', 'user_id'];
}
