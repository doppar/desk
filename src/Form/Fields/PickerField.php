<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

abstract class PickerField extends Field
{
    /**
     * Get an input with a button that opens a panel to pick a value from
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @param string $placeholder
     * @param string $icon
     * @param array<string, scalar|null> $settings
     * @return string
     */
    protected function picker(string|array $value, string $attributes, string $placeholder, string $icon, array $settings = []): string
    {
        return '<div class="dk-input"><input data-control' . $this->attributes([
            'type' => 'text',
            'value' => $this->line($value),
            'placeholder' => $this->placeholder !== '' ? $this->getPlaceholder() : $placeholder,
            'maxlength' => strlen($placeholder),
            'autocomplete' => 'off',
            'spellcheck' => 'false',
        ] + $settings) . "{$attributes}><button type=\"button\" class=\"dk-input__button\" data-open aria-label=\"" . Text::escape(Words::of('Open the list')) . "\" aria-haspopup=\"dialog\"" . ($this->locked ? ' disabled' : '') . '>' . Icon::svg($icon) . '</button></div>';
    }
}
