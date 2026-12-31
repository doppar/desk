<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class WeekField extends PickerField
{
    protected bool $date = false;

    /**
     * Store the Monday of the week, for a date column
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
        return 'week';
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        $text = is_scalar($input) ? strtoupper(trim((string) $input)) : '';

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            ? (new \DateTimeImmutable("{$parts[1]}-{$parts[2]}-{$parts[3]}"))->format('o-\WW')
            : $text;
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
        $week = $this->line($value);

        return $week === '' || $this->monday($week)?->format('o-\WW') === $week ? null : Words::of('Write a week such as 2026-W53.');
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return string|null
     */
    public function parse(string $value): ?string
    {
        return $value === '' ? null : ($this->date ? $this->monday($value)?->format('Y-m-d') : $value);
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
        return $this->picker($value, $attributes, 'YYYY-Www', 'calendar');
    }

    /**
     * Get the first day of a week
     *
     * @param string $week
     * @return \DateTimeImmutable|null
     */
    private function monday(string $week): ?\DateTimeImmutable
    {
        return preg_match('/^(\d{4})-W(\d{2})$/D', $week, $parts) === 1
            ? (new \DateTimeImmutable('today'))->setISODate((int) $parts[1], (int) $parts[2])
            : null;
    }
}
