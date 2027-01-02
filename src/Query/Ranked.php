<?php

namespace Doppar\Desk\Query;

use Phaseolies\Database\Entity\Builder;

final class Ranked
{
    /**
     * Put the rows with these keys first, in the same order, and the newest of the others after them
     *
     * @param Builder $query
     * @param string $name
     * @param list<int|string> $keys
     * @return void
     */
    public static function sort(Builder $query, string $name, array $keys): void
    {
        if ($keys !== []) {
            $places = implode(' ', array_map(static fn(int $place): string => "WHEN ? THEN {$place}", array_keys($keys)));
            $query->orderByRaw("CASE {$query->quoteIdentifier($name)} {$places} ELSE " . count($keys) . ' END ASC', $keys);
        }

        $query->orderBy($name, 'DESC');
    }
}
