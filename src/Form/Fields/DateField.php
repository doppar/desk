<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class DateField extends Field
{
    protected bool $time = false;

    /**
     * Ask for the time as well
     *
     * @param bool $time
     * @return static
     */
    public function withTime(bool $time = true): static
    {
        $this->time = $time;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'date';
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        $text = is_scalar($input) ? trim((string) $input) : '';

        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}))?/', $text, $parts) === 1) {
            return $this->time ? $parts[1] . ' ' . ($parts[2] ?? '00:00') : $parts[1];
        }

        return preg_match('/^\d{9,11}$/', $text) === 1 ? date($this->time ? 'Y-m-d H:i' : 'Y-m-d', (int) $text) : $text;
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
        $format = $this->time ? 'Y-m-d H:i' : 'Y-m-d';
        $date = \DateTimeImmutable::createFromFormat("!{$format}", $text);

        return $text === '' || ($date !== false && $date->format($format) === $text)
            ? null
            : ($this->time ? Words::of('Write a date and time such as 2026-12-31 18:00.') : Words::of('Write a date such as 2026-12-31.'));
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return string|null
     */
    public function parse(string $value): ?string
    {
        return $value === '' ? null : ($this->time ? "{$value}:00" : $value);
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
        return '<div class="dk-input"><input data-control' . $this->attributes([
            'type' => 'text',
            'value' => $this->line($value),
            'placeholder' => $this->placeholder !== '' ? $this->getPlaceholder() : ($this->time ? 'YYYY-MM-DD HH:MM' : 'YYYY-MM-DD'),
            'maxlength' => $this->time ? 16 : 10,
            'data-time' => $this->time,
            'autocomplete' => 'off',
        ]) . "{$attributes}><button type=\"button\" class=\"dk-input__button\" data-calendar aria-label=\"" . Text::escape(Words::of('Open the calendar')) . "\" aria-haspopup=\"dialog\"" . ($this->locked ? ' disabled' : '') . '>' . Icon::svg('calendar') . '</button></div>';
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return string
     */
    public function import(string $text): string
    {
        $isOther = preg_match('/^\d{1,2}\.\d{1,2}\.\d{4}\b/', $text) === 1 || preg_match('/^(?=.*\b\d{4}\b)(?=.*\b\d{1,2}\b).*[a-z]{3,}/i', $text) === 1;
        $time = $isOther ? strtotime($text) : false;

        return $time === false ? $text : date('Y-m-d H:i', $time);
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
        $date = date_create_immutable($text);

        return $date === false
            ? Text::escape($text)
            : '<time class="dk-date" datetime="' . $date->format('c') . '">' . Text::escape(Words::date($date, $this->time ? 'j M Y, H:i' : 'j M Y')) . '</time>';
    }
}
