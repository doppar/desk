<?php

namespace Doppar\Desk\Support;

use Phaseolies\Database\Entity\Builder;

final class Like
{
    /**
     * Escape the characters that have a meaning in LIKE, where the database can
     *
     * SQLite has no default escape character, so there "_" keeps matching any single character.
     *
     * @param Builder $query
     * @param string $text
     * @return string
     */
    public static function escape(Builder $query, string $text): string
    {
        return $query->getDriver() === 'sqlite' ? $text : addcslashes($text, '\\%_');
    }

    /**
     * Get the operator for text that must not be found
     *
     * @param Builder $query
     * @return string
     */
    public static function negation(Builder $query): string
    {
        return $query->getDriver() === 'pgsql' ? 'NOT ILIKE' : 'NOT LIKE';
    }
}
