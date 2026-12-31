<?php

namespace Doppar\Desk\Support;

use DateTimeInterface;

final class Words
{
    private const NUMBER = '1,234.5';

    /**
     * Get a text in the language of the current user, or the text itself when it has no translation
     *
     * @param string $text
     * @param array<string, string|int> $values
     * @return string
     */
    public static function of(string $text, array $values = []): string
    {
        if ($text === '') {
            return '';
        }

        $line = app(Languages::class)->line($text) ?? $text;

        return self::fill(is_array($line) ? ($line['other'] ?? $text) : $line, $values);
    }

    /**
     * Get the text that goes with a number, in the language of the current user
     *
     * @param int $count
     * @param string $one
     * @param string $many
     * @param array<string, string|int> $values
     * @return string
     */
    public static function count(int $count, string $one, string $many, array $values = []): string
    {
        $languages = app(Languages::class);
        $line = $languages->line($many) ?? ($count === 1 ? $one : $many);

        if (is_array($line)) {
            $line = $line[Plural::form($languages->current(), $count)] ?? $line['other'] ?? $many;
        }

        return self::fill($line, $values + ['count' => self::number($count)]);
    }

    /**
     * Get a text the way it was written in the code, whatever language is on
     *
     * @param \Closure(): string $text
     * @return string
     */
    public static function untranslated(\Closure $text): string
    {
        return app(Languages::class)->untranslated($text);
    }

    /**
     * Get a label the way it is written inside a sentence
     *
     * @param string $label
     * @return string
     */
    public static function inside(string $label): string
    {
        $isName = preg_match('/^.\p{Lu}/u', $label) === 1 || str_starts_with(app(Languages::class)->current(), 'de');

        return $isName ? $label : mb_lcfirst($label);
    }

    /**
     * Get several texts as one
     *
     * @param array<int|string, string> $texts
     * @return string
     */
    public static function list(array $texts): string
    {
        return implode(self::of(', '), $texts);
    }

    /**
     * Write a number
     *
     * @param int|float $number
     * @param int $decimals
     * @return string
     */
    public static function number(int|float $number, int $decimals = 0): string
    {
        preg_match('/^1(\D*)234(\D+)5$/u', self::of(self::NUMBER), $marks);

        return number_format($number, $decimals, $marks[2] ?? '.', $marks[1] ?? ',');
    }

    /**
     * Write a date with the names of days and months in the language of the current user
     *
     * @param DateTimeInterface $date
     * @param string $format
     * @return string
     */
    public static function date(DateTimeInterface $date, string $format): string
    {
        return (string) preg_replace_callback('/\\\\?./su', static fn(array $part): string => match ($part[0]) {
            'D', 'l', 'F', 'a', 'A' => self::of($date->format($part[0])),
            'M' => self::of($date->format('M') === 'May' ? 'May (short)' : $date->format('M')),
            default => $date->format($part[0]),
        }, self::of($format));
    }

    /**
     * Write how long ago a moment was, or how far away it is
     *
     * @param DateTimeInterface $date
     * @return string
     */
    public static function ago(DateTimeInterface $date): string
    {
        $seconds = time() - $date->getTimestamp();
        $away = abs($seconds);
        $isPast = $seconds >= 0;

        foreach (['year' => 31536000, 'month' => 2592000, 'day' => 86400, 'hour' => 3600, 'minute' => 60] as $unit => $length) {
            if ($away < $length) {
                continue;
            }

            $count = intdiv($away, $length);

            return match (true) {
                $unit === 'year' && $isPast => self::count($count, ':count year ago', ':count years ago'),
                $unit === 'year' => self::count($count, 'in :count year', 'in :count years'),
                $unit === 'month' && $isPast => self::count($count, ':count month ago', ':count months ago'),
                $unit === 'month' => self::count($count, 'in :count month', 'in :count months'),
                $unit === 'day' && $isPast => self::count($count, ':count day ago', ':count days ago'),
                $unit === 'day' => self::count($count, 'in :count day', 'in :count days'),
                $unit === 'hour' && $isPast => self::count($count, ':count hour ago', ':count hours ago'),
                $unit === 'hour' => self::count($count, 'in :count hour', 'in :count hours'),
                $isPast => self::count($count, ':count minute ago', ':count minutes ago'),
                default => self::count($count, 'in :count minute', 'in :count minutes'),
            };
        }

        return self::of('just now');
    }

    /**
     * Put values in the places of a text that start with a colon
     *
     * @param string $line
     * @param array<string, string|int> $values
     * @return string
     */
    private static function fill(string $line, array $values): string
    {
        $places = [];

        foreach ($values as $name => $value) {
            $places[":{$name}"] = (string) $value;
        }

        return $places === [] ? $line : strtr($line, $places);
    }
}
