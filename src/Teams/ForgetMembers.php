<?php

namespace Doppar\Desk\Teams;

use Phaseolies\Database\Entity\Model;

final class ForgetMembers
{
    /**
     * Forget the memberships of a person or a company that is deleted for good
     *
     * @param Model $model
     * @return void
     */
    public function handle(Model $model): void
    {
        if ($model->getSoftDeleteColumn() !== null && !$model->isForceDeleting()) {
            return;
        }

        is_a($model, (string) app(Teams::class)->entity())
            ? app(Members::class)->forgetTeam((string) $model->getKey())
            : app(Members::class)->forgetUser((string) $model->getKey());
    }
}
