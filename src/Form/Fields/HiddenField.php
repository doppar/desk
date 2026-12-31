<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;

class HiddenField extends Field
{
    protected bool $locked = true;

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
     * Get the HTML of the field, which nobody sees
     *
     * @param string|list<string> $value
     * @param bool $isNew
     * @return string
     */
    public function html(string|array $value, bool $isNew): string
    {
        return '<div class="dk-entry--unseen" data-type="hidden"' . $this->attributes(['data-field' => $this->name, 'data-label' => $this->getLabel()]) . '>'
            . $this->control($value, '') . '<p class="dk-entry__error" hidden></p></div>';
    }

    /**
     * Get the HTML of the part that keeps the value
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    protected function control(string|array $value, string $attributes): string
    {
        return '<input type="hidden" data-control disabled value="' . Text::escape($this->line($value)) . "\"{$attributes}>";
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
     * Determine if the page of a row shows the field
     *
     * @return bool
     */
    public function isShown(): bool
    {
        return false;
    }
}
