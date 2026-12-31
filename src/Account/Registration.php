<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Support\Facades\Auth;
use Phaseolies\Support\Facades\Hash;

final class Registration
{
    private const TAKEN = 'There already is an account with this email address.';

    /**
     * @param Login $login
     * @param Access $access
     */
    public function __construct(private readonly Login $login, private readonly Access $access) {}

    /**
     * Create an account and get the page to continue on, unless somebody has to give it access first
     *
     * @param array<string, mixed> $input
     * @return string|null
     */
    public function register(array $input): ?string
    {
        Throttle::visitor('register', 'email', 10);

        $data = Input::check($input, [
            'name' => 'required|max:255',
            'email' => 'required|email|max:255',
        ]);
        $password = Input::newPassword($input);

        if (Users::isTaken($data['email'])) {
            throw new InvalidInput(['email' => Words::of(self::TAKEN)]);
        }

        $user = $this->create($data['name'], Users::normalize($data['email']), $password);

        if (EmailVerification::isPending($user)) {
            app()->defer(static fn() => EmailVerification::send($user));
        }

        Auth::login($user);

        if (!$this->access->isAllowed()) {
            Auth::logout();

            return null;
        }

        return $this->login->finish('email');
    }

    /**
     * Create an account for an address that was proven by a link, and get the page to continue on
     *
     * @param array<string, mixed> $input
     * @param string $email
     * @param \Closure(Authable): string $created
     * @return string
     */
    public function accept(array $input, string $email, \Closure $created): string
    {
        Throttle::visitor('register', 'name', 10);

        $data = Input::check($input, ['name' => 'required|max:255']);
        $user = $this->create($data['name'], $email, Input::newPassword($input));
        EmailVerification::confirm($user);
        $url = $created($user);
        Auth::login($user);
        $this->login->finish('name');

        return $url;
    }

    /**
     * Save the new user
     *
     * @param string $name
     * @param string $email
     * @param string $password
     * @return Authable
     */
    private function create(string $name, string $email, string $password): Authable
    {
        $model = Users::model();

        try {
            $model::create(['name' => $name, 'email' => $email, $model->getAuthPasswordName() => Hash::make($password)]);
        } catch (\Throwable $exception) {
            throw Users::isTaken($email) ? new InvalidInput(['email' => Words::of(self::TAKEN)]) : $exception;
        }

        return Users::findBy($email) ?? throw new \RuntimeException(Words::of('The account could not be created.'));
    }
}
