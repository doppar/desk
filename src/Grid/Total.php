<?php

namespace Doppar\Desk\Grid;

use Doppar\Desk\Support\Words;

enum Total: string
{
    case Sum = 'sum';
    case Average = 'average';
    case Lowest = 'lowest';
    case Highest = 'highest';
    case Earliest = 'earliest';
    case Latest = 'latest';
    case Filled = 'filled';
    case Missing = 'empty';
    case Different = 'different';
    case Own = 'own';

    /**
     * Get the name people see
     *
     * @return string
     */
    public function label(): string
    {
        return match ($this) {
            self::Sum => Words::of('Sum'),
            self::Average => Words::of('Average'),
            self::Lowest => Words::of('Lowest'),
            self::Highest => Words::of('Highest'),
            self::Earliest => Words::of('Earliest'),
            self::Latest => Words::of('Latest'),
            self::Filled => Words::of('Filled'),
            self::Missing => Words::of('Empty'),
            self::Different => Words::of('Different'),
            self::Own => Words::of('Own'),
        };
    }

    /**
     * Determine if the total is a number of rows, and not a value of the column
     *
     * @return bool
     */
    public function isCount(): bool
    {
        return in_array($this, [self::Filled, self::Missing, self::Different], true);
    }

    /**
     * Write the total in SQL
     *
     * @param string $column
     * @return string
     */
    public function expression(string $column): string
    {
        return match ($this) {
            self::Sum => "COALESCE(SUM({$column}), 0)",
            self::Average => "AVG({$column})",
            self::Lowest, self::Earliest => "MIN({$column})",
            self::Highest, self::Latest => "MAX({$column})",
            self::Filled => "COUNT({$column})",
            self::Missing => "COUNT(*) - COUNT({$column})",
            self::Different => "COUNT(DISTINCT {$column})",
            self::Own => throw new \LogicException('A total of your own has no SQL.'),
        };
    }
}
