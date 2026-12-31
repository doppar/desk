<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class TextareaField extends Field
{
    protected int $rows = 4;

    protected ?int $max = null;

    /**
     * Set the height of an empty field
     *
     * @param int $rows
     * @return static
     */
    public function rows(int $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    /**
     * Set how many characters the value may have
     *
     * @param int $max
     * @return static
     */
    public function max(int $max): static
    {
        $this->max = $max;

        return $this;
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
        return $this->max !== null && mb_strlen($this->line($value)) > $this->max ? Words::count($this->max, 'Use at most :count character.', 'Use at most :count characters.') : null;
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
        return '<textarea class="dk-area" data-control' . $this->attributes([
            'rows' => $this->rows,
            'style' => "--rows:{$this->rows}",
            'placeholder' => $this->getPlaceholder(),
            'maxlength' => $this->max,
        ]) . "{$attributes}>\n" . Text::escape($this->line($value)) . '</textarea>';
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        return '<div class="dk-lines">' . Text::escape($this->line($value)) . '</div>';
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
