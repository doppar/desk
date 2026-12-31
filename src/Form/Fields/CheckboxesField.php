<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;

class CheckboxesField extends MultiSelectField
{
    protected int $columns = 1;

    /**
     * Show the options in columns, for a long list
     *
     * @param int $columns
     * @return static
     */
    public function columns(int $columns): static
    {
        $this->columns = max(1, $columns);

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'checkboxes';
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
        $options = $this->getOptions();

        foreach (array_diff((array) $value, array_map(strval(...), array_keys($options))) as $unknown) {
            $options[$unknown] = $unknown;
        }

        foreach ($options as $key => $label) {
            $html .= '<label class="dk-tick"><input type="checkbox" value="' . Text::escape($key) . '"' . (in_array((string) $key, (array) $value, true) ? ' checked' : '')
                . ($this->locked ? ' disabled' : '') . '><i>' . Icon::svg('check') . '</i><span>' . Text::escape($label) . '</span></label>';
        }

        return "<div class=\"dk-ticks\" role=\"group\" style=\"--columns:{$this->columns}\" data-control aria-labelledby=\"field-{$this->name}-label\" aria-describedby=\"field-{$this->name}-error\">{$html}</div>";
    }
}
