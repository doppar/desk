<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Support\Json;
use Phaseolies\Database\Entity\Model;

class Invitation extends Model
{
    protected $table = 'desk_team_invitations';

    /**
     * @var list<string>
     */
    protected $creatable = ['team_id', 'email', 'roles', 'token', 'invited_by', 'expires_at'];

    /**
     * Get the roles that come with the invitation
     *
     * @return list<int>
     */
    public function roleIds(): array
    {
        return array_map(intval(...), array_values(Json::decode($this->roles)));
    }

    /**
     * Determine if the link does not work any more
     *
     * @return bool
     */
    public function isExpired(): bool
    {
        return strtotime((string) $this->expires_at) < time();
    }
}
