<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Support\Facades\Hash;

final class PasswordCheck
{
    /**
     * Make sure that the password of a user was typed
     *
     * @param Authable $user
     * @param mixed $password
     * @param string $field
     * @return string
     */
    public static function confirm(Authable $user, mixed $password, string $field = 'password'): string
    {
        $password = Input::check([$field => $password], [$field => 'required|max:255'])[$field];

        $throttle = new Throttle('confirm:' . $user->getAuthIdentifier(), $field);
        $throttle->ensureAllowed();

        if (!Hash::check($password, (string) $user->getAuthPassword())) {
            $throttle->fail(Words::of('The password is not correct.'));
        }

        $throttle->clear();

        return $password;
    }
}
