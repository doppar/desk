<?php

namespace Doppar\Desk\Form;

class InvalidForm extends \RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(count($errors) === 1 ? 'One field needs your attention.' : count($errors) . ' fields need your attention.');
    }
}
