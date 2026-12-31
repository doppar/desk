<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Support\Facades\Hash;

final class Account
{
    private const TAKEN = 'Another account has this email address.';

    /**
     * @param Authable $user
     */
    public function __construct(private readonly Authable $user) {}

    /**
     * Change the name and the email address
     *
     * @param array<string, mixed> $input
     * @return void
     */
    public function updateProfile(array $input): void
    {
        $data = Input::check($input, [
            'name' => 'required|max:255',
            'email' => 'required|email|max:255',
        ]);
        $before = (string) $this->user->email;
        $isMoved = Users::normalize($data['email']) !== Users::normalize($before);

        if ($isMoved) {
            PasswordCheck::confirm($this->user, $input['current_password'] ?? null, 'current_password');

            if (Users::isTaken($data['email'], $this->user)) {
                throw new InvalidInput(['email' => Words::of(self::TAKEN)]);
            }
        }

        try {
            $this->user->name = $data['name'];

            if ($isMoved) {
                $this->user->email = Users::normalize($data['email']);
            }

            $this->user->save();
        } catch (\Throwable $exception) {
            throw $isMoved ? $this->explain($exception, $data['email']) : $exception;
        }

        if ($isMoved) {
            EmailVerification::restart($this->user);
        }
    }

    /**
     * Get the reason why saving failed, when somebody else took the address in the same moment
     *
     * @param \Throwable $exception
     * @param string $email
     * @return \Throwable
     */
    private function explain(\Throwable $exception, string $email): \Throwable
    {
        return Users::isTaken($email, $this->user) ? new InvalidInput(['email' => Words::of(self::TAKEN)]) : $exception;
    }

    /**
     * Change the password and log out every other device
     *
     * @param array<string, mixed> $input
     * @return void
     */
    public function updatePassword(array $input): void
    {
        PasswordCheck::confirm($this->user, $input['current_password'] ?? null, 'current_password');

        $password = Input::newPassword($input);

        $this->user->{$this->user->getAuthPasswordName()} = Hash::make($password);

        if (!app('auth')->logoutOtherDevices($password)) {
            throw new \RuntimeException(Words::of('The password could not be saved.'));
        }
    }

    /**
     * Log out every device except this one
     *
     * @param mixed $password
     * @return void
     */
    public function logoutOtherDevices(mixed $password): void
    {
        app('auth')->logoutOtherDevices(PasswordCheck::confirm($this->user, $password));
    }
}
