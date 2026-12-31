<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Support\Words;

class InvalidForm extends \RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(Words::count(count($errors), 'One field needs your attention.', ':count fields need your attention.'));
    }
}
