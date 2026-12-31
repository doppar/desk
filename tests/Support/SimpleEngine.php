<?php

namespace Doppar\Desk\Tests\Support;

use Doppar\Desk\Meaning\Engine;
use Doppar\Desk\Meaning\Subject;

class SimpleEngine extends Engine
{
    private const TOPICS = [
        ['alpha', 'beta', 'secret', 'one', 'two'],
        ['toy', 'child', 'kid', 'play'],
        ['music', 'song', 'headphones', 'listen'],
        ['kitchen', 'knife', 'cook', 'food'],
    ];

    /**
     * @var array<string, array<int|string, list<float>>>
     */
    public array $kept = [];

    /**
     * @var list<string>
     */
    public array $read = [];

    public bool $installed = true;

    public bool $broken = false;

    public ?string $missing = null;

    public string $version = 'one';

    /**
     * @var list<int>
     */
    public array $looks = [];

    public function isInstalled(): bool
    {
        return $this->installed;
    }

    public function missingTable(): ?string
    {
        return $this->missing;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function embed(string $text): array
    {
        if ($this->broken) {
            throw new \RuntimeException('The model is gone.');
        }

        $this->read[] = $text;
        $words = preg_split('/\W+/', strtolower($text)) ?: [];

        $rest = array_fill(0, 61, 0.0);
        $rest[crc32($text) % 61] = 0.01;

        return [...$rest, ...array_map(static fn(array $topic): float => (float) count(array_intersect($words, $topic)), self::TOPICS)];
    }

    public function keep(Subject $subject, int|string $key, array $vector): void
    {
        $this->kept[$subject->key()][$key] = $vector;
    }

    public function forget(Subject $subject, int|string $key): void
    {
        unset($this->kept[$subject->key()][$key]);
    }

    public function nearest(Subject $subject, array $vector, int $limit): array
    {
        $this->looks[] = $limit;
        $length = static fn(array $numbers): float => sqrt(array_sum(array_map(static fn(float $number): float => $number ** 2, $numbers)));
        $scores = array_map(
            static fn(array $kept): float => array_sum(array_map(static fn(float $a, float $b): float => $a * $b, $kept, $vector)) / ($length($kept) * $length($vector)),
            $this->kept[$subject->key()] ?? []
        );
        arsort($scores);

        return array_slice($scores, 0, $limit, true);
    }
}
