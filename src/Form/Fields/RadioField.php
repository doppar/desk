<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;

class RadioField extends SelectField
{
    /**
     * @var array<int|string, string>
     */
    protected array $notes = [];

    /**
     * Set a line under each option that explains it
     *
     * @param array<int|string, string> $notes
     * @return static
     */
    public function notes(array $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'radio';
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
        $html = '';

        foreach ($this->getOptions() as $key => $label) {
            $note = isset($this->notes[$key]) ? '<small>' . Text::escape($this->notes[$key]) . '</small>' : '';
            $html .= '<label class="dk-tick dk-tick--round"><input type="radio" name="' . Text::escape($this->name) . '" value="' . Text::escape($key) . '"'
                . ((string) $key === $value ? ' checked' : '') . ($this->locked ? ' disabled' : '') . '><i></i><span>' . Text::escape($label) . "{$note}</span></label>";
        }

        return "<div class=\"dk-ticks\" role=\"radiogroup\" data-control aria-labelledby=\"field-{$this->name}-label\" aria-describedby=\"field-{$this->name}-error\">{$html}</div>";
    }
}
