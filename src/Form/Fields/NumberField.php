<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class NumberField extends TextField
{
    protected int $decimals = 0;

    protected int|float|null $least = null;

    protected int|float|null $most = null;

    /**
     * Set how many decimals the number may have
     *
     * @param int $decimals
     * @return static
     */
    public function decimals(int $decimals): static
    {
        $this->decimals = $decimals;

        return $this;
    }

    /**
     * Ask for an amount of money
     *
     * @param string $symbol
     * @param int $decimals
     * @return static
     */
    public function money(string $symbol = '$', int $decimals = 2): static
    {
        return $this->prefix($symbol)->decimals($decimals);
    }

    /**
     * Set the lowest and the highest number
     *
     * @param int|float|null $least
     * @param int|float|null $most
     * @return static
     */
    public function between(int|float|null $least, int|float|null $most = null): static
    {
        $this->least = $least;
        $this->most = $most;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'number';
    }

    /**
     * Get the value of a row in the form that the browser sends
     *
     * @param Model $record
     * @return string
     */
    public function value(Model $record): string
    {
        $value = $this->line(parent::value($record));

        return str_contains($value, '.') && is_numeric($value) && stripos($value, 'e') === false ? rtrim(rtrim($value, '0'), '.') : $value;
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
        $number = $this->line($value);

        return match (true) {
            $number === '' => null,
            preg_match('/^-?\d+(\.\d+)?$/', $number) !== 1 => Words::of('Write a number.'),
            strlen(rtrim(explode('.', $number)[1] ?? '', '0')) > $this->decimals => $this->decimals === 0 ? Words::of('Write a whole number.') : Words::count($this->decimals, 'Use at most :count decimal.', 'Use at most :count decimals.'),
            $this->least !== null && $number < $this->least => Words::of('Write :number or more.', ['number' => (string) $this->least]),
            $this->most !== null && $number > $this->most => Words::of('Write :number or less.', ['number' => (string) $this->most]),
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
        return $this->box($this->attributes([
            'type' => 'number',
            'value' => $this->line($value),
            'placeholder' => $this->getPlaceholder(),
            'step' => 'any',
            'min' => $this->least,
            'max' => $this->most,
            'inputmode' => $this->decimals === 0 ? 'numeric' : 'decimal',
            'autocomplete' => 'off',
        ]) . $attributes);
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return string
     */
    public function import(string $text): string
    {
        $number = trim(str_replace(array_filter([$this->prefix, $this->suffix, '$', '€', '£', '%', ' ', "\u{A0}"]), '', $text));

        return preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $number) === 1 ? str_replace(',', '', $number) : $number;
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

        if (!is_numeric($text)) {
            return Text::escape($text);
        }

        $decimals = max($this->decimals, strlen(rtrim(substr((string) strrchr($text, '.'), 1), '0')));
        $sign = $text < 0 ? '−' : '';

        return Text::escape($sign . $this->prefix . Words::number(abs($text + 0), $decimals) . $this->suffix);
    }

    /**
     * Get the value that the copy of a row starts with
     *
     * @param Model $original
     * @return string|list<string>
     */
    public function copy(Model $original): string|array
    {
        return Field::copy($original);
    }
}
