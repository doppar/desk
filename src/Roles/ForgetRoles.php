<?php

namespace Doppar\Desk\Roles;

use Phaseolies\Database\Entity\Model;

final class ForgetRoles
{
    /**
     * Take the roles away from a user who is deleted for good
     *
     * @param Model $user
     * @return void
     */
    public function handle(Model $user): void
    {
        if ($user->getSoftDeleteColumn() === null || $user->isForceDeleting()) {
            app(Roles::class)->forget((string) $user->getKey());
        }
    }
}
