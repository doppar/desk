<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class TextField extends Field
{
    protected string $kind = 'text';

    protected ?int $max = null;

    protected string $prefix = '';

    protected string $suffix = '';

    protected ?string $source = null;

    /**
     * @var list<string>
     */
    protected array $suggestions = [];

    /**
     * Ask for an email address
     *
     * @return static
     */
    public function email(): static
    {
        $this->kind = 'email';

        return $this;
    }

    /**
     * Ask for a web address
     *
     * @return static
     */
    public function url(): static
    {
        $this->kind = 'url';

        return $this;
    }

    /**
     * Ask for a phone number
     *
     * @return static
     */
    public function tel(): static
    {
        $this->kind = 'tel';

        return $this;
    }

    /**
     * Set how many characters the value may have
     *
     * @param int $max
     * @return static
     */
    public function max(int $max): static
    {
        $this->max = $max;

        return $this;
    }

    /**
     * Set the text in front of the value
     *
     * @param string $prefix
     * @return static
     */
    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    /**
     * Set the text behind the value
     *
     * @param string $suffix
     * @return static
     */
    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * Offer values while somebody types, who may still write another one
     *
     * @param list<string> $suggestions
     * @return static
     */
    public function suggestions(array $suggestions): static
    {
        $this->suggestions = $suggestions;

        return $this;
    }

    /**
     * Write the value for an address from another field, until somebody changes it
     *
     * @param string $field
     * @return static
     */
    public function slugFrom(string $field): static
    {
        $this->source = $field;

        return $this;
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

        return match (true) {
            $text === '' => null,
            $this->max !== null && mb_strlen($text) > $this->max => Words::count($this->max, 'Use at most :count character.', 'Use at most :count characters.'),
            $this->kind === 'email' && filter_var($text, FILTER_VALIDATE_EMAIL) === false => Words::of('Write an email address such as name@example.com.'),
            $this->kind === 'url' && (filter_var($text, FILTER_VALIDATE_URL) === false || preg_match('#^https?://#i', $text) !== 1) => Words::of('Write an address that starts with https://.'),
            $this->kind === 'tel' && preg_match('#^\+?[\d\s().\-/]*\d[\d\s().\-/]*((x|ext\.?)\s*\d+)?$#iD', $text) !== 1 => Words::of('Write a phone number such as +1 555 010 2030.'),
            default => null,
        };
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
        $list = $this->suggestions === [] ? null : "field-{$this->name}-list";
        $offers = implode('', array_map(static fn(string $text): string => '<option value="' . Text::escape($text) . '"></option>', $this->suggestions));

        return $this->box($this->attributes([
            'type' => $this->kind,
            'value' => $this->line($value),
            'placeholder' => $this->getPlaceholder(),
            'maxlength' => $this->max,
            'data-slug' => $this->source,
            'list' => $list,
            'autocomplete' => 'off',
            'spellcheck' => $this->kind === 'text' && $this->source === null ? null : 'false',
        ]) . $attributes) . ($list === null ? '' : '<datalist id="' . Text::escape($list) . "\">{$offers}</datalist>");
    }

    /**
     * Get the HTML of an input with what is in front of it and behind it
     *
     * @param string $attributes
     * @return string
     */
    protected function box(string $attributes): string
    {
        return '<div class="dk-input">'
            . ($this->prefix === '' ? '' : '<span>' . Text::escape($this->prefix) . '</span>')
            . "<input data-control{$attributes}>"
            . ($this->suffix === '' ? '' : '<span>' . Text::escape($this->suffix) . '</span>')
            . '</div>';
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        $text = $this->line($value);
        $address = match ($this->kind) {
            'email' => "mailto:{$text}",
            'tel' => 'tel:' . preg_replace('/[^\d+]/', '', $text),
            'url' => preg_match('#^https?://#i', $text) === 1 ? $text : null,
            default => null,
        };
        $html = Text::escape($this->prefix . $text . $this->suffix);

        return $address === null
            ? $html
            : '<a class="dk-link" href="' . Text::escape($address) . '"' . ($this->kind === 'url' ? ' target="_blank" rel="noopener noreferrer"' : '') . ">{$html}</a>";
    }
}
