<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class KeyValueField extends Field
{
    protected string $keyLabel = 'Name';

    protected string $valueLabel = 'Value';

    /**
     * Set the headings above the names and the values
     *
     * @param string $key
     * @param string $value
     * @return static
     */
    public function headings(string $key, string $value): static
    {
        $this->keyLabel = $key;
        $this->valueLabel = $value;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'keyvalue';
    }

    /**
     * Determine if the field can be a part of a repeated group
     *
     * @return bool
     */
    public function isRepeatable(): bool
    {
        return false;
    }

    /**
     * Get the pairs of a row
     *
     * @param Model $record
     * @return string
     */
    public function value(Model $record): string
    {
        return $this->read($this->pairs(Json::decode($record->{$this->name})));
    }

    /**
     * Get the pairs a new row starts with
     *
     * @return string
     */
    public function initial(): string
    {
        $default = $this->default instanceof \Closure ? ($this->default)() : $this->default;

        return $this->read($this->pairs(Json::decode($default)));
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        $pairs = [];

        foreach (is_array($input) ? $input : [] as $pair) {
            $name = is_array($pair) && is_scalar($pair[0] ?? null) ? trim(Text::plain($pair[0])) : '';
            $value = is_array($pair) && is_scalar($pair[1] ?? null) ? trim(Text::plain($pair[1])) : '';

            if ($name !== '' || $value !== '') {
                $pairs[] = [$name, $value];
            }
        }

        return $pairs === [] ? '' : Json::encode($pairs);
    }

    /**
     * Bring back the pairs of an unfinished form
     *
     * @param mixed $value
     * @return string
     */
    public function resume(mixed $value): string
    {
        return $this->read(Json::decode($value));
    }

    /**
     * Get what the browser needs to show a value
     *
     * @param string|list<string> $value
     * @return array<int|string, mixed>
     */
    public function state(string|array $value): array
    {
        return Json::decode($value);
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
        $names = array_column(Json::decode($value), 0);

        return match (true) {
            in_array('', $names, true) => Words::of('Give every value a :name.', ['name' => Words::inside(Words::of($this->keyLabel))]),
            count($names) !== count(array_unique($names)) => Words::of('Use every :name only once.', ['name' => Words::inside(Words::of($this->keyLabel))]),
            default => null,
        };
    }

    /**
     * Put the value in the row before it is saved, with numbers and lists that nobody changed as they were
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        $before = $isNew ? [] : Json::decode($record->{$this->name});
        $stored = new \stdClass();

        foreach (Json::decode($value) as [$name, $text]) {
            $stored->{$name} = array_key_exists($name, $before) && trim(Text::plain($before[$name])) === $text ? $before[$name] : $text;
        }

        if ($value !== '' || !$isNew) {
            $this->put($record, $this->name, $value === '' ? null : Json::encode($stored));
        }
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
        return '<div class="dk-pairs" role="group" data-control data-state="' . $this->json($this->state($value)) . '"' . $this->attributes([
            'data-key' => Words::of($this->keyLabel),
            'data-value' => Words::of($this->valueLabel),
            'data-locked' => $this->locked,
            'aria-labelledby' => "field-{$this->name}-label",
            'aria-describedby' => "field-{$this->name}-error",
        ]) . '></div>';
    }

    /**
     * Turn names with values into pairs, which keep their order in the browser
     *
     * @param array<int|string, mixed> $values
     * @return list<array{string, string}>
     */
    private function pairs(array $values): array
    {
        return array_map(static fn(int|string $name, mixed $value): array => [(string) $name, Text::plain($value)], array_keys($values), $values);
    }

    /**
     * Determine if a file can fill the field
     *
     * @return bool
     */
    public function isImportable(): bool
    {
        return false;
    }

    /**
     * Get the text of a value for the history of a row, with a line for each pair
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        return implode("\n", array_map(static fn(array $pair): string => "{$pair[0]}: {$pair[1]}", Json::decode($value)));
    }

    /**
     * Get what to fill in so that a row has an earlier value again
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return array<int|string, mixed>
     */
    public function revive(string|array $value, Model $record): array
    {
        return Json::decode($value);
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        $rows = array_map(
            static fn(array $pair): string => '<tr><td>' . Text::escape($pair[0]) . '</td><td>' . Text::escape($pair[1]) . '</td></tr>',
            Json::decode($this->line($value))
        );

        return $rows === [] ? '' : '<div class="dk-list"><table><thead><tr><th>' . Text::escape(Words::of($this->keyLabel)) . '</th><th>' . Text::escape(Words::of($this->valueLabel)) . '</th></tr></thead><tbody>'
            . implode('', $rows) . '</tbody></table></div>';
    }

    /**
     * Determine if the value needs the whole width of its block
     *
     * @return bool
     */
    public function isWide(): bool
    {
        return true;
    }
}
