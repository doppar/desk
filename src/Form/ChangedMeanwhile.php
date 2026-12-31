<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Support\Words;

class ChangedMeanwhile extends \RuntimeException
{
    /**
     * @param list<string> $labels
     */
    public function __construct(public readonly array $labels)
    {
        parent::__construct(Words::of('Somebody else changed :fields after you opened this page.', ['fields' => Words::list($labels)]));
    }
}
