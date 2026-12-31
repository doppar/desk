<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Support\Languages;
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

    /**
     * Get the message of a rule in the language of the panel, or the one of the application
     *
     * @param string $rule
     * @param string $fieldName
     * @param array<string, mixed> $replace
     * @return string
     */
    protected function getErrorMessage(string $rule, string $fieldName, array $replace = [])
    {
        $languages = app(Languages::class);
        $language = $languages->current();
        $line = $language === 'en' ? null : $languages->lines($language)["validation.{$rule}"] ?? null;

        if (!is_string($line)) {
            return parent::getErrorMessage($rule, $fieldName, $replace);
        }

        $places = [':attribute' => $this->getAttributeName($fieldName)];

        foreach ($replace as $name => $value) {
            $places[':' . ltrim((string) $name, ':')] = (string) $value;
        }

        return strtr($line, $places);
    }
}
