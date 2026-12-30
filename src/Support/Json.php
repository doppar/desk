<?php

namespace Doppar\Desk\Support;

final class Json
{
    /**
     * Turn a value into JSON to store
     *
     * @param mixed $value
     * @return string
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * Read a stored list or object, whether or not the entity casts it
     *
     * @param mixed $value
     * @return array<int|string, mixed>
     */
    public static function decode(mixed $value): array
    {
        if (is_object($value)) {
            $value = method_exists($value, 'all') ? $value->all() : json_encode($value);
        }

        if (is_string($value)) {
            $value = json_decode($value, true) ?? $value;
        }

        return is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]);
    }
}
