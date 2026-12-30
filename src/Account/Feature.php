<?php

namespace Doppar\Desk\Account;

enum Feature: string
{
    case Login = 'login';
    case Registration = 'registration';
    case PasswordReset = 'password_reset';
    case EmailVerification = 'verify_email';
    case Profile = 'profile';
    case TwoFactor = 'two_factor';

    /**
     * Determine if the panel offers this feature
     *
     * @return bool
     */
    public function isOn(): bool
    {
        $isDefault = !in_array($this, [self::Registration, self::EmailVerification], true);
        $isOn = filter_var(config("desk.account.{$this->value}", $isDefault), FILTER_VALIDATE_BOOLEAN);

        return $isOn && (!in_array($this, [self::Registration, self::PasswordReset], true) || self::Login->isOn());
    }
}
