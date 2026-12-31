<?php

namespace Doppar\Desk\Support;

final class Plural
{
    /**
     * Get which form of a word goes with a number: zero, one, two, few, many or other
     *
     * @param string $language
     * @param int $count
     * @return string
     */
    public static function form(string $language, int $count): string
    {
        $count = abs($count);
        $ten = $count % 10;
        $hundred = $count % 100;

        return match (strtolower(strtok($language, '-') ?: '')) {
            'id', 'ja', 'ko', 'lo', 'ms', 'my', 'th', 'vi', 'zh' => 'other',
            'am', 'as', 'bn', 'fa', 'fr', 'gu', 'hi', 'hy', 'kn', 'pt', 'zu' => $count < 2 ? 'one' : 'other',
            'ar' => match (true) {
                $count < 3 => ['zero', 'one', 'two'][$count],
                $hundred >= 3 && $hundred <= 10 => 'few',
                $hundred >= 11 => 'many',
                default => 'other',
            },
            'he' => match ($count) {
                1 => 'one',
                2 => 'two',
                default => 'other',
            },
            'be', 'ru', 'uk' => match (true) {
                $ten === 1 && $hundred !== 11 => 'one',
                $ten >= 2 && $ten <= 4 && ($hundred < 12 || $hundred > 14) => 'few',
                default => 'many',
            },
            'bs', 'hr', 'sr' => match (true) {
                $ten === 1 && $hundred !== 11 => 'one',
                $ten >= 2 && $ten <= 4 && ($hundred < 12 || $hundred > 14) => 'few',
                default => 'other',
            },
            'pl' => match (true) {
                $count === 1 => 'one',
                $ten >= 2 && $ten <= 4 && ($hundred < 12 || $hundred > 14) => 'few',
                default => 'many',
            },
            'cs', 'sk' => match (true) {
                $count === 1 => 'one',
                $count >= 2 && $count <= 4 => 'few',
                default => 'other',
            },
            default => $count === 1 ? 'one' : 'other',
        };
    }
}
