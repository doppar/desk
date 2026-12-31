<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;
use Phaseolies\Auth\Authable;
use Phaseolies\Cache\RateLimiter;
use Phaseolies\Support\Facades\Crypt;

final class TwoFactor
{
    private const SETUP = 'desk.two_factor_setup';

    private const SECONDS = 600;

    /**
     * @param Authable $user
     */
    public function __construct(private readonly Authable $user) {}

    /**
     * Determine if this user can use two-factor authentication
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return Feature::TwoFactor->isOn() && Users::has($this->user, 'two_factor_secret') && Users::has($this->user, 'two_factor_recovery_codes');
    }

    /**
     * Determine if this user logs in with a code
     *
     * @return bool
     */
    public function isOn(): bool
    {
        return $this->user->getTwoFactorSecret() !== null;
    }

    /**
     * Prepare a secret that counts once a code confirms it
     *
     * @param mixed $password
     * @return array{secret: string, qr: string}
     */
    public function start(mixed $password): array
    {
        PasswordCheck::confirm($this->user, $password);

        if ($this->isOn()) {
            throw new InvalidInput(['password' => Words::of('Two-factor authentication is already on.')]);
        }

        $secret = Totp::secret();
        session()->put(self::SETUP, ['secret' => Crypt::encrypt($secret), 'expires' => time() + self::SECONDS]);

        return [
            'secret' => implode(' ', str_split($secret, 4)),
            'qr' => Totp::qrCode($secret, (string) $this->user->email),
        ];
    }

    /**
     * Turn on two-factor authentication and get the recovery codes
     *
     * @param mixed $code
     * @return list<string>
     */
    public function confirm(mixed $code): array
    {
        $code = Input::check(['code' => $code], ['code' => 'required|max:20'])['code'];

        $throttle = new Throttle('two-factor-setup:' . $this->user->getAuthIdentifier(), 'code', 10);
        $throttle->ensureAllowed();

        $setup = session()->get(self::SETUP);

        if ($this->isOn() || !is_array($setup) || (int) ($setup['expires'] ?? 0) < time()) {
            throw new InvalidInput(['code' => Words::of('The setup took too long. Close this and start again.')]);
        }

        $secret = (string) Crypt::decrypt((string) $setup['secret']);
        $step = Totp::step($secret, $code);

        if ($step === null) {
            $throttle->fail(Words::of('That code is not correct. Check the app and try again.'));
        }

        $throttle->clear();
        session()->forget(self::SETUP);

        if (method_exists($this->user, 'enableTwoFactor')) {
            return $this->user->enableTwoFactor($secret, $step);
        }

        $this->isFresh($step);
        $codes = self::newCodes();
        Users::save($this->user, ['two_factor_secret' => Crypt::encrypt($secret), 'two_factor_recovery_codes' => self::encode($codes)]);

        return $codes;
    }

    /**
     * Replace the recovery codes
     *
     * @param mixed $password
     * @return list<string>
     */
    public function replaceCodes(mixed $password): array
    {
        PasswordCheck::confirm($this->user, $password);

        if (!$this->isOn()) {
            throw new InvalidInput(['password' => Words::of('Two-factor authentication is off.')]);
        }

        if (method_exists($this->user, 'replaceRecoveryCodes')) {
            return $this->user->replaceRecoveryCodes();
        }

        $codes = self::newCodes();
        Users::save($this->user, ['two_factor_recovery_codes' => self::encode($codes)]);

        return $codes;
    }

    /**
     * Turn off two-factor authentication
     *
     * @param mixed $password
     * @return void
     */
    public function disable(mixed $password): void
    {
        PasswordCheck::confirm($this->user, $password);

        if (method_exists($this->user, 'disableTwoFactor')) {
            $this->user->disableTwoFactor();

            return;
        }

        Users::save($this->user, ['two_factor_secret' => null, 'two_factor_recovery_codes' => null]);
    }

    /**
     * Get the number of recovery codes that still work
     *
     * @return int
     */
    public function codesLeft(): int
    {
        return method_exists($this->user, 'recoveryCodesLeft') ? $this->user->recoveryCodesLeft() : count($this->codes());
    }

    /**
     * Accept a code of the authenticator app, once
     *
     * @param string $code
     * @return bool
     */
    public function accept(string $code): bool
    {
        if (method_exists($this->user, 'acceptTwoFactorCode')) {
            return $this->user->acceptTwoFactorCode($code);
        }

        $step = $this->isOn() ? Totp::step((string) Crypt::decrypt((string) $this->user->getTwoFactorSecret()), $code) : null;

        return $step !== null && $this->isFresh($step);
    }

    /**
     * Use up the code of a period, and tell if nobody used it before
     *
     * @param int $step
     * @return bool
     */
    private function isFresh(int $step): bool
    {
        return app(RateLimiter::class)->hit(sha1("desk|code|{$this->user->getAuthIdentifier()}|{$step}"), 120) === 1;
    }

    /**
     * Accept a recovery code, once
     *
     * @param string $code
     * @return bool
     */
    public function acceptRecovery(string $code): bool
    {
        if (method_exists($this->user, 'acceptRecoveryCode')) {
            return $this->user->acceptRecoveryCode($code);
        }

        $code = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $code));
        $codes = $this->codes();
        $left = array_values(array_filter($codes, static fn(string $known): bool => !hash_equals($known, $code)));
        $before = $this->user->getTwoFactorRecoveryCodes();

        if (count($left) === count($codes)) {
            return false;
        }

        $query = $this->user->newQuery();
        $changed = db()->connection($this->user->getConnectionName())->execute(
            "UPDATE {$query->quoteIdentifier($this->user->getTable())} SET two_factor_recovery_codes = ? WHERE {$query->quoteIdentifier($this->user->getKeyName())} = ? AND two_factor_recovery_codes = ?",
            [$left === [] ? null : self::encode($left), $this->user->getAuthIdentifier(), $before],
        );

        return $changed > 0;
    }

    /**
     * Get the recovery codes that still work
     *
     * @return list<string>
     */
    private function codes(): array
    {
        $stored = $this->user->getTwoFactorRecoveryCodes();
        $codes = $stored === null ? [] : Crypt::decrypt($stored);

        return is_array($codes) ? array_values(array_map(strval(...), $codes)) : [];
    }

    /**
     * Make new recovery codes
     *
     * @return list<string>
     */
    private static function newCodes(): array
    {
        return array_map(static fn(): string => strtoupper(bin2hex(random_bytes(5))), range(1, 8));
    }

    /**
     * Get recovery codes the way the framework stores them
     *
     * @param list<string> $codes
     * @return string
     */
    private static function encode(array $codes): string
    {
        return Crypt::encrypt((string) json_encode($codes));
    }
}
