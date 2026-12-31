<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Grid\Concerns\HasOptions;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class MultiSelectField extends ListField
{
    use HasOptions;

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'multiselect';
    }

    /**
     * Bring what the browser sent into the order of the options
     *
     * @param mixed $input
     * @return list<string>
     */
    public function read(mixed $input): array
    {
        $values = parent::read($input);
        $known = array_map(strval(...), array_keys($this->options));

        return [...array_values(array_intersect($known, $values)), ...array_values(array_diff($values, $known))];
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
        $before = $record->getKey() === null ? [] : $this->value($record);
        $unknown = array_diff((array) $value, array_map(strval(...), array_keys($this->options)), $before);

        return $unknown === [] ? parent::problem($value, $record) : Words::of('Pick from the options.');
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
        $options = [];

        foreach ($this->getOptions() as $key => $label) {
            $options[] = ['value' => (string) $key, 'label' => $label];
        }

        $empty = $this->getPlaceholder('Pick some');

        return '<div class="dk-relation" data-control data-value="' . $this->json((array) $value) . '" data-options="' . $this->json($options) . '" data-placeholder="' . Text::escape($empty) . '">'
            . "<button type=\"button\" class=\"dk-select\" aria-haspopup=\"dialog\"{$attributes}><span class=\"is-blank\">" . Text::escape($empty) . '</span>' . Icon::svg('down') . '</button></div>';
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return list<string>
     */
    public function import(string $text): array
    {
        return array_map($this->optionOf(...), parent::import($text));
    }

    /**
     * Get the text of each part of a value that is a list
     *
     * @param list<string> $values
     * @return list<string>
     */
    public function items(array $values): array
    {
        $options = $this->getOptions();

        return array_map(static fn(string $value): string => $options[$value] ?? $value, $values);
    }
}
