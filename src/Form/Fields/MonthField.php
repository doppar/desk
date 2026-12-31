<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class MonthField extends PickerField
{
    protected bool $date = false;

    /**
     * Store the first day of the month, for a date column
     *
     * @param bool $date
     * @return static
     */
    public function asDate(bool $date = true): static
    {
        $this->date = $date;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'month';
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

        return preg_match('/^(\d{4}-\d{2})-\d{2}/', $text, $parts) === 1 ? $parts[1] : $text;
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
        $month = $this->line($value);

        return $month === '' || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) === 1 ? null : Words::of('Write a month such as 2026-12.');
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return string|null
     */
    public function parse(string $value): ?string
    {
        return $value === '' ? null : ($this->date ? "{$value}-01" : $value);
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
        return $this->picker($value, $attributes, 'YYYY-MM', 'calendar');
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
        $date = date_create_immutable("{$text}-01");

        return Text::escape($date === false ? $text : Words::date($date, 'F Y'));
    }
}
