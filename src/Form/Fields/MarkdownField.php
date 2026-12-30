<?php

namespace Doppar\Desk\Form\Fields;

class MarkdownField extends TextareaField
{
    protected int $rows = 10;

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'markdown';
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
        return '<div class="dk-rich dk-markdown">' . parent::control($value, $attributes) . '</div>';
    }
}
