<?php

namespace Doppar\Desk\Form;

use Phaseolies\Support\Validation\Sanitizer;

class FieldSanitizer extends Sanitizer
{
    /**
     * @param array<string, string> $data
     * @param array<string, string> $rules
     * @param array<string, string> $labels
     */
    public function __construct(array $data, array $rules, private readonly array $labels)
    {
        parent::__construct($data, $rules);
    }

    /**
     * Get the first problem of every field
     *
     * @return array<string, string>
     */
    public function problems(): array
    {
        if ($this->validate()) {
            return [];
        }

        return array_map(static fn(array $messages): string => (string) reset($messages), $this->errors);
    }

    /**
     * Get the displayable name of the attribute.
     *
     * @param string $fieldName
     * @return string
     */
    protected function getAttributeName(string $fieldName): string
    {
        return $this->labels[$fieldName] ?? parent::getAttributeName($fieldName);
    }
}
