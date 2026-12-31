<?php

namespace Doppar\Desk\Generator;

enum Kind
{
    case Text;
    case LongText;
    case Integer;
    case Decimal;
    case Boolean;
    case Date;
    case Moment;
    case Time;
    case Json;
    case Options;
    case Binary;

    /**
     * Get the kind of value that a type of the database holds
     *
     * @param string $type
     * @return self
     */
    public static function of(string $type): self
    {
        $type = strtolower(trim($type));

        return match (true) {
            preg_match('/^(tinyint\(1\)|bool)/', $type) === 1 => self::Boolean,
            preg_match('/^(interval|point|int4range|int8range)/', $type) === 1 => self::Text,
            preg_match('/int|serial|^year/', $type) === 1 => self::Integer,
            preg_match('/^(dec|num|real|double|float|money)/', $type) === 1 => self::Decimal,
            preg_match('/^(datetime|timestamp)/', $type) === 1 => self::Moment,
            str_starts_with($type, 'date') => self::Date,
            str_starts_with($type, 'time') => self::Time,
            str_starts_with($type, 'json') => self::Json,
            preg_match('/^(enum)/', $type) === 1 => self::Options,
            preg_match('/blob|binary|bytea|^bit|geometry|vector/', $type) === 1 => self::Binary,
            preg_match('/text|clob/', $type) === 1 => self::LongText,
            default => self::Text,
        };
    }

    /**
     * Determine if the value is written as text
     *
     * @return bool
     */
    public function isText(): bool
    {
        return $this === self::Text || $this === self::LongText;
    }
}
