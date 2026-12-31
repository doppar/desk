<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;

final class EmailVerification
{
    private const PAGE = 'verify-email';

    private const COLUMN = 'email_verified_at';

    private const MINUTES = 24 * 60;

    /**
     * Determine if a user has to confirm their email address before they can go on
     *
     * @param object|null $user
     * @return bool
     */
    public static function isPending(?object $user): bool
    {
        if (!$user instanceof Authable || !Feature::EmailVerification->isOn()) {
            return false;
        }

        if (!Users::has($user, self::COLUMN)) {
            throw new \LogicException('Add a nullable "' . self::COLUMN . "\" column to the \"{$user->getTable()}\" table, or turn off \"verify_email\" in config/desk.php.");
        }

        return $user->{self::COLUMN} === null;
    }

    /**
     * Send the link again
     *
     * @param Authable $user
     * @return void
     */
    public static function resend(Authable $user): void
    {
        $throttle = new Throttle('verify-email:' . $user->getAuthIdentifier(), 'email', 3);
        $throttle->ensureAllowed();
        $throttle->hit();

        app()->defer(static fn() => self::send($user));
    }

    /**
     * Ask for a new confirmation after the email address changed
     *
     * @param Authable $user
     * @return void
     */
    public static function restart(Authable $user): void
    {
        if (Users::has($user, self::COLUMN)) {
            Users::save($user, [self::COLUMN => null]);
        }

        if (self::isPending($user)) {
            app()->defer(static fn() => self::send($user));
        }
    }

    /**
     * Confirm the address of a link
     *
     * @param string $id
     * @param string $expires
     * @param string $signature
     * @return bool
     */
    public static function verify(string $id, string $expires, string $signature): bool
    {
        $user = Users::find($id);

        if ($user === null || !SignedLink::isValid(self::PAGE, $user, '', $expires, $signature)) {
            return false;
        }

        self::confirm($user);

        return true;
    }

    /**
     * Remember that the address belongs to the user
     *
     * @param Authable $user
     * @return void
     */
    public static function confirm(Authable $user): void
    {
        if (Users::has($user, self::COLUMN) && $user->{self::COLUMN} === null) {
            Users::save($user, [self::COLUMN => (string) now()]);
        }
    }

    /**
     * Send the link
     *
     * @param Authable $user
     * @return void
     */
    public static function send(Authable $user): void
    {
        LinkMail::deliver(
            $user,
            Words::of('Confirm your email address for :site', ['site' => (string) config('app.name')]),
            Words::of('Confirm that this is your email address.'),
            Words::of('Confirm email address'),
            SignedLink::make(self::PAGE, $user, '', self::MINUTES),
            Words::of('This link works for one day. If you do not know this account, ignore this email.'),
        );
    }
}
