<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class ColorField extends PickerField
{
    /**
     * @var list<string>
     */
    protected array $swatches = [];

    /**
     * Offer a few colors to pick with one click, such as those of a brand
     *
     * @param list<string> $colors
     * @return static
     */
    public function swatches(array $colors): static
    {
        $this->swatches = array_map($this->read(...), $colors);

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'color';
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        $text = is_scalar($input) ? trim((string) $input) : '';

        if (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/iD', $text, $parts) !== 1) {
            return $text;
        }

        $digits = strtolower($parts[1]);

        return '#' . (strlen($digits) === 3 ? $digits[0] . $digits[0] . $digits[1] . $digits[1] . $digits[2] . $digits[2] : $digits);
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
        $color = $this->line($value);

        return $color === '' || preg_match('/^#[0-9a-f]{6}$/D', $color) === 1 ? null : Words::of('Write a color such as #8486ff.');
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
        return $this->picker($value, $attributes, '#RRGGBB', 'palette', ['data-swatches' => implode(',', $this->swatches)]);
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        $color = $this->line($value);
        $sample = preg_match('/^#[0-9a-f]{3,8}$/i', $color) === 1 ? "<i class=\"dk-sample\" style=\"background:{$color}\"></i>" : '';

        return $sample . '<span class="dk-mono" dir="ltr">' . Text::escape($color) . '</span>';
    }
}
