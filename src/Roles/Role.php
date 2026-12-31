<?php

namespace Doppar\Desk\Roles;

use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Table;
use Doppar\Desk\Teams\TeamAssignment;
use Phaseolies\Database\Entity\Attributes\Hook;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\LinkMany;

class Role extends Model
{
    protected $table = 'desk_roles';

    /**
     * @var list<string>
     */
    protected $creatable = ['name', 'description', 'permissions'];

    /**
     * Get the people who have the role
     *
     * @return LinkMany
     */
    public function people(): LinkMany
    {
        return $this->linkMany(Assignment::class, 'role_id');
    }

    /**
     * Determine if the role may do everything
     *
     * @return bool
     */
    public function isAdministrator(): bool
    {
        return in_array($this->is_admin, [true, 1, '1', 't'], true);
    }

    /**
     * Get what the role may do, such as "posts.update"
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return array_values(array_filter(Json::decode($this->permissions), is_string(...)));
    }

    /**
     * Take the role away from everybody when it is gone
     *
     * @return void
     */
    #[Hook('after_deleted')]
    public function release(): void
    {
        Assignment::query()->where('role_id', $this->getKey())->delete();

        if (Table::exists(new TeamAssignment())) {
            TeamAssignment::query()->where('role_id', $this->getKey())->delete();
        }

        app(Roles::class)->flush();
    }

    /**
     * Use the new permissions at once
     *
     * @return void
     */
    #[Hook('after_created')]
    #[Hook('after_updated')]
    public function refresh(): void
    {
        app(Roles::class)->flush();
    }
}
