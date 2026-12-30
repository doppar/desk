<?php

namespace Doppar\Desk\Support;

final class Text
{
    /**
     * Turn a column, relation or class name into words
     *
     * @param string $name
     * @return string
     */
    public static function headline(string $name): string
    {
        $words = (string) preg_replace(['/([a-z0-9])([A-Z])/', '/[_.\-\s]+/', '/\s+id$/i'], ['$1 $2', ' ', ''], $name);

        return ucfirst(strtolower(trim($words)));
    }

    /**
     * Turn text into the form that is used in filters and addresses
     *
     * @param string $text
     * @return string
     */
    public static function slug(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($text)), '-');
    }

    /**
     * Get the plural of an English word
     *
     * @param string $word
     * @return string
     */
    public static function plural(string $word): string
    {
        return match (true) {
            preg_match('/[^aeiou]y$/i', $word) === 1 => substr($word, 0, -1) . 'ies',
            preg_match('/(s|x|z|ch|sh)$/i', $word) === 1 => $word . 'es',
            default => $word . 's',
        };
    }

    /**
     * Get the first letters of a name
     *
     * @param string $name
     * @return string
     */
    public static function initials(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, 3, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(static fn(string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters));
    }

    /**
     * Escape text for HTML
     *
     * @param mixed $text
     * @return string
     */
    public static function escape(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Turn a value of a row into text
     *
     * @param mixed $value
     * @return string
     */
    public static function plain(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
