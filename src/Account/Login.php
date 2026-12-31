<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Support\Facades\Auth;
use Phaseolies\Support\Facades\Hash;

final class Login
{
    public const INTENDED = 'desk.intended';

    private const EXPIRES = 'desk.two_factor_expires';

    private const SECONDS = 600;

    /**
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(private readonly DeskManager $desk, private readonly Access $access) {}

    /**
     * Log in with a password and get the page to continue on
     *
     * @param array<string, mixed> $input
     * @return string
     */
    public function attempt(array $input): string
    {
        $column = Users::model()->getAuthKeyName();
        $data = Input::check(['email' => $input['email'] ?? null, 'password' => $input['password'] ?? null], [
            'email' => $column === 'email' ? 'required|email|max:255' : 'required|max:255',
            'password' => 'required|max:255',
        ]);

        Throttle::visitor('login', 'email', 30);

        $throttle = new Throttle('login:' . Users::normalize($data['email']) . '|' . request()->ip(), 'email');
        $throttle->ensureAllowed();

        $user = Users::findBy($data['email'], $column);
        $isCorrect = Hash::check($data['password'], (string) ($user?->getAuthPassword() ?: Hash::make('no account')));

        if ($user === null || !$isCorrect) {
            $throttle->fail($column === 'email' ? Words::of('The email address or password is not correct.') : Words::of('The name or password is not correct.'));
        }

        $throttle->clear();

        Auth::login($user, filter_var($input['remember'] ?? false, FILTER_VALIDATE_BOOLEAN));

        if (Auth::hasTwoFactorEnabled($user)) {
            session()->regenerate();
            session()->put(self::EXPIRES, time() + self::SECONDS);

            return $this->desk->url('two-factor');
        }

        return $this->finish('email');
    }

    /**
     * Get the user who still has to type a code
     *
     * @return Authable|null
     */
    public function pendingUser(): ?Authable
    {
        $id = session()->get('2fa_' . app('auth')->name() . '_user_id');

        if ($id === null || (int) session()->get(self::EXPIRES, 0) < time()) {
            return null;
        }

        $user = Users::find((string) $id);

        return $user !== null && Auth::hasTwoFactorEnabled($user) ? $user : null;
    }

    /**
     * Finish the login with a code and get the page to continue on
     *
     * @param array<string, mixed> $input
     * @return string
     */
    public function complete(array $input): string
    {
        $user = $this->pendingUser();

        if ($user === null) {
            return $this->desk->url('login');
        }

        $code = Input::check($input, ['code' => 'required|max:20'])['code'];
        $isRecovery = filter_var($input['recovery'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $throttle = new Throttle('two-factor:' . $user->getAuthIdentifier(), 'code');
        $throttle->ensureAllowed();

        $twoFactor = new TwoFactor($user);

        if (!($isRecovery ? $twoFactor->acceptRecovery($code) : $twoFactor->accept($code))) {
            $throttle->fail(Words::of('That code is not correct.'));
        }

        $throttle->clear();

        Auth::completeTwoFactorLogin();
        session()->forget(self::EXPIRES);

        return $this->finish('code');
    }

    /**
     * Get the page to continue on, or log out somebody who may not open the panel
     *
     * @param string $field
     * @return string
     */
    public function finish(string $field): string
    {
        if (!$this->access->isAllowed()) {
            Auth::logout();

            throw new InvalidInput([$field => Words::of('This account does not have access to this panel.')]);
        }

        if (!$this->access->canOpen()) {
            return $this->desk->url('verify-email');
        }

        $intended = session()->pull(self::INTENDED);

        return is_string($intended) ? $intended : $this->desk->url();
    }
}
