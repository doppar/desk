<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Grid\Concerns\HasOptions;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class SelectField extends Field
{
    use HasOptions;

    protected bool $inline = false;

    /**
     * Show every option beside the others, for a short list
     *
     * @param bool $inline
     * @return static
     */
    public function inline(bool $inline = true): static
    {
        $this->inline = $inline;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return $this->inline ? 'radio' : 'select';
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
        return $value === '' || array_key_exists($this->line($value), $this->options) ? null : Words::of('Pick one of the options.');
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
        $value = $this->line($value);

        if ($this->inline) {
            return $this->radios($value);
        }

        $options = [];

        foreach ($this->getOptions() as $key => $label) {
            $options[] = [
                'value' => (string) $key,
                'label' => $label,
                'color' => isset($this->colors[$key]) ? $this->colorOf($key) : null,
                'icon' => isset($this->colors[$key]) || isset($this->icons[$key]) ? $this->iconOf($key) : null,
            ];
        }

        $label = $value === '' ? $this->getPlaceholder('Pick one') : $this->labelOf($value);

        return '<button type="button" class="dk-select" aria-haspopup="dialog" data-control data-value="' . Text::escape($value) . '" data-options="' . $this->json($options) . '"'
            . $this->attributes(['data-placeholder' => $this->getPlaceholder()]) . "{$attributes}><span" . ($value === '' ? ' class="is-blank"' : '') . '>' . Text::escape($label) . '</span>' . Icon::svg('down') . '</button>';
    }

    /**
     * Get the HTML of the options beside each other
     *
     * @param string $value
     * @return string
     */
    private function radios(string $value): string
    {
        $html = '';

        foreach ($this->getOptions() as $key => $label) {
            $icon = isset($this->colors[$key]) || isset($this->icons[$key]) ? '<i class="dk-choice__icon dk-choice__icon--' . $this->colorOf($key) . '">' . Icon::svg($this->iconOf($key)) . '</i>' : '';
            $html .= '<label class="dk-choice"><input type="radio" name="' . Text::escape($this->name) . '" value="' . Text::escape($key) . '"'
                . ((string) $key === $value ? ' checked' : '') . ($this->locked ? ' disabled' : '') . "><span>{$icon}" . Text::escape($label) . '</span></label>';
        }

        return "<div class=\"dk-choices\" role=\"radiogroup\" data-control aria-labelledby=\"field-{$this->name}-label\" aria-describedby=\"field-{$this->name}-error\">{$html}</div>";
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return string
     */
    public function import(string $text): string
    {
        return $this->optionOf($text);
    }

    /**
     * Get the text of a value for the history of a row
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        return $this->labelOf($this->line($value));
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        $value = $this->line($value);

        return $this->colors === [] && $this->icons === []
            ? Text::escape($this->labelOf($value))
            : '<span class="dk-badge dk-badge--' . Text::escape($this->colorOf($value)) . '">' . Icon::svg($this->iconOf($value)) . Text::escape($this->labelOf($value)) . '</span>';
    }
}
