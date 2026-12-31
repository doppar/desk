<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;

class ToggleField extends Field
{
    protected string $text = '';

    /**
     * Set the text beside the switch
     *
     * @param string $text
     * @return static
     */
    public function text(string $text): static
    {
        $this->text = $text;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'toggle';
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        return filter_var($input, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return int
     */
    public function parse(string $value): int
    {
        return (int) $value;
    }

    /**
     * Get the HTML of the part that people fill in
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    protected function control(string|array $value, string $attributes): string
    {
        return '<span class="dk-switch"><input type="checkbox" role="switch" data-control' . ($value === '1' ? ' checked' : '') . "{$attributes}><i></i>"
            . ($this->text === '' ? '' : "<label for=\"field-{$this->name}\">" . Text::escape($this->text) . '</label>') . '</span>';
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return string
     * @throws \InvalidArgumentException
     */
    public function import(string $text): string
    {
        return match (mb_strtolower($text)) {
            '1', 'yes', 'true', 'on', 'y' => '1',
            '0', 'no', 'false', 'off', 'n' => '0',
            default => throw new \InvalidArgumentException('Write yes or no.'),
        };
    }

    /**
     * Get the text of a value for the history of a row
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        return $value === '1' ? 'On' : 'Off';
    }
}
