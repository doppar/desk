<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class TimeField extends PickerField
{
    protected int $step = 5;

    /**
     * Set how many minutes are between the times to pick from
     *
     * @param int $minutes
     * @return static
     */
    public function step(int $minutes): static
    {
        $this->step = max(1, min(60, $minutes));

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'time';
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

        return preg_match('/^(?:\d{4}-\d{2}-\d{2}[T ])?(\d{1,2}):(\d{2})(?::\d{2}(?:\.\d+)?)?$/', $text, $parts) === 1
            ? str_pad($parts[1], 2, '0', STR_PAD_LEFT) . ":{$parts[2]}"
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
        $time = $this->line($value);

        return $time === '' || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) === 1 ? null : Words::of('Write a time such as 18:30.');
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return string|null
     */
    public function parse(string $value): ?string
    {
        return $value === '' ? null : "{$value}:00";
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
        return $this->picker($value, $attributes, 'HH:MM', 'clock', ['data-step' => $this->step]);
    }
}
