<?php

namespace Doppar\Desk\Account;

use OTPHP\TOTP as Generator;
use ParagonIE\ConstantTime\Base32;
use Phaseolies\Support\Facades\Auth;

final class Totp
{
    private const PERIOD = 30;

    /**
     * Get a new secret
     *
     * @return string
     */
    public static function secret(): string
    {
        return Base32::encodeUpper(random_bytes(20));
    }

    /**
     * Get the period that a code belongs to, when it is correct
     *
     * @param string $secret
     * @param string $code
     * @return int|null
     */
    public static function step(string $secret, string $code): ?int
    {
        $code = (string) preg_replace('/\s+/', '', $code);
        $now = intdiv(time(), self::PERIOD);

        return array_find([$now, $now - 1, $now + 1], static fn(int $step): bool => hash_equals(self::at($secret, $step), $code));
    }

    /**
     * Get the code of a period
     *
     * @param string $secret
     * @param int $step
     * @return string
     */
    public static function at(string $secret, int $step): string
    {
        return $secret === '' || $step < 0 ? '' : Generator::createFromSecret($secret)->at($step * self::PERIOD);
    }

    /**
     * Get the picture that an authenticator app scans
     *
     * @param string $secret
     * @param string $email
     * @return string
     */
    public static function qrCode(string $secret, string $email): string
    {
        if ($secret === '') {
            return '';
        }

        $totp = Generator::createFromSecret($secret);
        $totp->setLabel(str_replace(':', '', $email) ?: 'account');
        $totp->setIssuer(str_replace(':', '', (string) config('app.name')) ?: 'Desk');

        $image = Auth::generateTwoFactorQrCode($totp->getProvisioningUri());

        return str_starts_with($image, 'data:') ? $image : 'data:image/svg+xml;base64,' . base64_encode($image);
    }
}
