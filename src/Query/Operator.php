<?php

namespace Doppar\Desk\Query;

enum Operator: string
{
    case Is = '';
    case Equal = '=';
    case Above = '>';
    case AtLeast = '>=';
    case Below = '<';
    case AtMost = '<=';
    case Between = '..';

    /**
     * Determine if the operator compares sizes
     *
     * @return bool
     */
    public function isComparison(): bool
    {
        return !in_array($this, [self::Is, self::Equal], true);
    }
}
