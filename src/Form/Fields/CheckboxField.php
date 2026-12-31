<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class CheckboxField extends ToggleField
{
    /**
     * Get what is wrong with a value besides the validation rules
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function problem(string|array $value, Model $record): ?string
    {
        return $value !== '1' && $this->isRequired($record->getKey() === null) ? Words::of('Tick this box to go on.') : null;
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
        return '<label class="dk-tick"><input type="checkbox" data-control' . ($value === '1' ? ' checked' : '') . "{$attributes}><i>" . Icon::svg('check') . '</i>'
            . '<span>' . Text::escape($this->text === '' ? $this->getLabel() : Words::of($this->text)) . '</span></label>';
    }
}
