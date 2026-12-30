<?php

namespace Doppar\Desk\Form;

class ChangedMeanwhile extends \RuntimeException
{
    /**
     * @param list<string> $labels
     */
    public function __construct(public readonly array $labels)
    {
        parent::__construct('Somebody else changed ' . implode(', ', $labels) . ' after you opened this page.');
    }
}
