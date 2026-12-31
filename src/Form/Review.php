<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\HiddenField;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

final class Review
{
    /**
     * @param Form $form
     */
    public function __construct(private readonly Form $form) {}

    /**
     * Get the HTML of everything that somebody filled in, step by step
     *
     * @param array<string, string|list<string>> $values
     * @return string
     */
    public function html(array $values): string
    {
        $fields = array_intersect_key($this->form->getFields(), $values);
        $html = '';

        foreach ($this->form->getSteps() as $index => $step) {
            $rows = '';

            foreach ($step->getNames() as $name) {
                if (isset($fields[$name]) && !$fields[$name] instanceof HiddenField) {
                    $rows .= $this->row($fields[$name], $values[$name]);
                }
            }

            if ($rows === '') {
                continue;
            }

            $title = Text::escape($step->getTitle());
            $label = Text::escape(Words::of('Edit :title', ['title' => $step->getTitle()]));
            $html .= "<section class=\"dk-section dk-review\"><header><h2>{$title}</h2>"
                . "<button type=\"button\" class=\"dk-text-button\" data-dk-to=\"{$index}\" aria-label=\"{$label}\">" . Icon::svg('pencil') . Text::escape(Words::of('Edit')) . '</button>'
                . "</header><dl class=\"dk-facts\">{$rows}</dl></section>";
        }

        return $html;
    }

    /**
     * Get the HTML of one value
     *
     * @param Field $field
     * @param string|list<string> $value
     * @return string
     */
    private function row(Field $field, string|array $value): string
    {
        $shown = $field->preview($value);
        $class = $shown !== '' && $field->isWide() ? ' class="is-wide"' : '';

        return "<div{$class}><dt>" . Text::escape($field->getLabel()) . '</dt><dd>' . ($shown === '' ? '<span class="dk-empty">—</span>' : $shown) . '</dd></div>';
    }
}
