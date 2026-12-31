<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Languages;
use Phaseolies\Database\Entity\Model;

final class ForgetLanguage
{
    /**
     * Forget the language of a user who is deleted for good
     *
     * @param Model $user
     * @return void
     */
    public function handle(Model $user): void
    {
        if ($user->getSoftDeleteColumn() === null || $user->isForceDeleting()) {
            app(Languages::class)->forget((string) $user->getKey());
        }
    }
}
