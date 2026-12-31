<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Cache\RateLimiter;
use Phaseolies\Support\Facades\Hash;

final class PasswordReset
{
    private const PAGE = 'reset-password';

    private const MINUTES = 60;

    /**
     * Send a link to choose a new password, when there is an account with this address
     *
     * @param array<string, mixed> $input
     * @return string
     */
    public static function request(array $input): string
    {
        $email = Input::check($input, ['email' => 'required|email|max:255'])['email'];

        Throttle::visitor('forgot-password', 'email', 6);

        app()->defer(static function () use ($email): void {
            $user = Users::findBy($email);

            if ($user !== null && !self::isRecent($user)) {
                self::send($user);
            }
        });

        return Words::of('If there is an account with this email address, we have sent a link to choose a new password. It works for one hour.');
    }

    /**
     * Get the user of a link that still works
     *
     * @param string $id
     * @param string $expires
     * @param string $signature
     * @return Authable|null
     */
    public static function user(string $id, string $expires, string $signature): ?Authable
    {
        $user = Users::find($id);

        return $user !== null && SignedLink::isValid(self::PAGE, $user, (string) $user->getAuthPassword(), $expires, $signature) ? $user : null;
    }

    /**
     * Save the new password
     *
     * @param string $id
     * @param string $expires
     * @param string $signature
     * @param array<string, mixed> $input
     * @return void
     */
    public static function complete(string $id, string $expires, string $signature, array $input): void
    {
        Throttle::visitor(self::PAGE, 'password', 10);

        $password = Input::newPassword($input);
        $user = self::user($id, $expires, $signature);

        if ($user === null) {
            throw new InvalidInput(['password' => Words::of('This link does not work any more. Ask for a new one.')]);
        }

        $changes = [$user->getAuthPasswordName() => Hash::make($password)];

        if (Users::has($user, $user->getRememberTokenName())) {
            $changes[$user->getRememberTokenName()] = null;
        }

        Users::save($user, $changes);
        EmailVerification::confirm($user);
    }

    /**
     * Send the link
     *
     * @param Authable $user
     * @return void
     */
    private static function send(Authable $user): void
    {
        LinkMail::deliver(
            $user,
            Words::of('Choose a new password for :site', ['site' => (string) config('app.name')]),
            Words::of('Someone asked for a new password for your account.'),
            Words::of('Choose new password'),
            SignedLink::make(self::PAGE, $user, (string) $user->getAuthPassword(), self::MINUTES),
            Words::of('This link works for one hour. If it was not you, ignore this email: nothing changes.'),
        );
    }

    /**
     * Determine if this user got a link in the last minute
     *
     * @param Authable $user
     * @return bool
     */
    private static function isRecent(Authable $user): bool
    {
        return app(RateLimiter::class)->hit(sha1('desk|reset-mail|' . $user->getAuthIdentifier()), 60) > 1;
    }
}
