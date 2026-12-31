<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class CodeField extends TextareaField
{
    protected int $rows = 8;

    protected bool $json = false;

    /**
     * Ask for JSON, which is checked and laid out neatly
     *
     * @param bool $json
     * @return static
     */
    public function asJson(bool $json = true): static
    {
        $this->json = $json;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'code';
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        $text = $this->line(parent::read($input));

        if (!$this->json || !json_validate($text) || preg_match('/\d{17}/', $text) === 1) {
            return $text;
        }

        return (string) json_encode(json_decode($text), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Get what is wrong with a value besides the validation rules
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function problem(string|array $value, Model $record): ?string
    {
        $text = $this->line($value);

        return $this->json && $text !== '' && !json_validate($text) ? Words::of('This is not valid JSON.') : parent::problem($value, $record);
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
        return '<div class="dk-code"><div class="dk-code__lines" aria-hidden="true"></div>'
            . parent::control($value, "{$attributes} wrap=\"off\" spellcheck=\"false\" autocapitalize=\"off\" autocomplete=\"off\"") . '</div>';
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        return '<pre class="dk-source" dir="ltr">' . Text::escape($this->line($value)) . '</pre>';
    }
}
