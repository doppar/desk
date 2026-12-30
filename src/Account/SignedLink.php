<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\DeskManager;
use Phaseolies\Auth\Authable;

final class SignedLink
{
    /**
     * Get the address of a link that works for a while
     *
     * The secret is a value that changes when the link is used, so it works only once.
     *
     * @param string $page
     * @param Authable $user
     * @param string $secret
     * @param int $minutes
     * @return string
     */
    public static function make(string $page, Authable $user, string $secret, int $minutes): string
    {
        $expires = time() + $minutes * 60;
        $id = rawurlencode((string) $user->getAuthIdentifier());
        $path = app(DeskManager::class)->url("{$page}/{$id}/{$expires}/" . self::sign($page, $user, $secret, $expires));

        return rtrim((string) config('app.url'), '/') . $path;
    }

    /**
     * Determine if a link was made for this user and still works
     *
     * @param string $page
     * @param Authable $user
     * @param string $secret
     * @param string $expires
     * @param string $signature
     * @return bool
     */
    public static function isValid(string $page, Authable $user, string $secret, string $expires, string $signature): bool
    {
        return ctype_digit($expires) && (int) $expires >= time()
            && hash_equals(self::sign($page, $user, $secret, (int) $expires), $signature);
    }

    /**
     * Sign a link
     *
     * @param string $page
     * @param Authable $user
     * @param string $secret
     * @param int $expires
     * @return string
     */
    private static function sign(string $page, Authable $user, string $secret, int $expires): string
    {
        $parts = ['desk', $page, (string) $user->getAuthIdentifier(), (string) $user->email, $secret, $expires];

        return hash_hmac('sha256', (string) json_encode($parts), app('crypt')->getAppKey());
    }
}
