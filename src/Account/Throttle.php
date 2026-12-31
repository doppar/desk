<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;
use Phaseolies\Cache\RateLimiter;

final class Throttle
{
    private const SECONDS = 60;

    private readonly string $key;

    private readonly RateLimiter $limiter;

    /**
     * @param string $key
     * @param string $field
     * @param int $attempts
     */
    public function __construct(string $key, private readonly string $field, private readonly int $attempts = 5)
    {
        $this->key = sha1("desk|{$key}");
        $this->limiter = app(RateLimiter::class);
    }

    /**
     * Count an attempt of the current visitor
     *
     * @param string $action
     * @param string $field
     * @param int $attempts
     * @return void
     */
    public static function visitor(string $action, string $field, int $attempts): void
    {
        $throttle = new self("{$action}|" . request()->ip(), $field, $attempts);
        $throttle->ensureAllowed();
        $throttle->hit();
    }

    /**
     * Stop when there were too many attempts
     *
     * @return void
     */
    public function ensureAllowed(): void
    {
        if (!$this->limiter->tooManyAttempts($this->key, $this->attempts)) {
            return;
        }

        $seconds = $this->limiter->availableIn($this->key);

        if ($seconds <= 0) {
            $this->clear();

            return;
        }

        throw new InvalidInput([$this->field => Words::count($seconds, 'Too many attempts. Try again in :count second.', 'Too many attempts. Try again in :count seconds.')]);
    }

    /**
     * Count an attempt
     *
     * @return void
     */
    public function hit(): void
    {
        $this->limiter->hit($this->key, self::SECONDS);
    }

    /**
     * Count a failed attempt and refuse the input
     *
     * @param string $message
     * @return never
     */
    public function fail(string $message): never
    {
        $this->hit();

        throw new InvalidInput([$this->field => $message]);
    }

    /**
     * Forget the attempts
     *
     * @return void
     */
    public function clear(): void
    {
        $this->limiter->clear($this->key);
    }
}
