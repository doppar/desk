<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Support\Words;

final class Devices
{
    private const LIMIT = 20;

    private const BROWSERS = [
        'Edge' => '/Edg/',
        'Opera' => '/OPR|Opera/',
        'Firefox' => '/Firefox|FxiOS/',
        'Chrome' => '/Chrome|CriOS/',
        'Safari' => '/Safari/',
    ];

    private const PLATFORMS = [
        'iPhone' => '/iPhone/',
        'iPad' => '/iPad/',
        'Android' => '/Android/',
        'Windows' => '/Windows/',
        'macOS' => '/Macintosh/',
        'Linux' => '/Linux|X11/',
    ];

    /**
     * Get the devices the current user is logged in on, this one first
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public static function all(): array
    {
        $others = array_values(array_filter(app('auth')->sessions(), static fn(array $session): bool => !$session['is_current']));
        $items = array_map(
            static fn(array $session): array => self::describe($session['user_agent'], $session['ip_address'], (int) $session['last_activity']),
            array_slice($others, 0, self::LIMIT - 1),
        );

        return [
            'items' => [self::describe(request()->headers->get('User-Agent'), request()->ip()), ...$items],
            'total' => count($others) + 1,
        ];
    }

    /**
     * Describe a device
     *
     * @param string|null $agent
     * @param string|null $ip
     * @param int|null $seen
     * @return array<string, mixed>
     */
    public static function describe(?string $agent, ?string $ip, ?int $seen = null): array
    {
        return [
            'name' => Words::of(':browser on :system', [
                'browser' => self::match(self::BROWSERS, (string) $agent) ?? Words::of('Unknown browser'),
                'system' => self::match(self::PLATFORMS, (string) $agent) ?? Words::of('an unknown system'),
            ]),
            'isMobile' => preg_match('/iPhone|iPad|Android|Mobile/', (string) $agent) === 1,
            'ip' => $ip ?? Words::of('Unknown address'),
            'isCurrent' => $seen === null,
            'seen' => $seen === null ? Words::of('active now') : Words::of('active :time', ['time' => Words::ago(new \DateTimeImmutable("@{$seen}"))]),
        ];
    }

    /**
     * Get the first name whose pattern matches
     *
     * @param array<string, string> $patterns
     * @param string $agent
     * @return string|null
     */
    private static function match(array $patterns, string $agent): ?string
    {
        return array_find_key($patterns, static fn(string $pattern): bool => preg_match($pattern, $agent) === 1);
    }
}
