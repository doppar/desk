<?php

namespace Doppar\Desk\Form\Fields;

use Phaseolies\Database\Entity\Model;

class TagsField extends ListField
{
    private const LENGTH = 100;

    /**
     * @var list<string>
     */
    protected array $suggestions = [];

    /**
     * Offer words while somebody types
     *
     * @param list<string> $suggestions
     * @return static
     */
    public function suggestions(array $suggestions): static
    {
        $this->suggestions = $suggestions;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'tags';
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
        foreach ((array) $value as $word) {
            if (mb_strlen($word) > self::LENGTH) {
                return 'Use at most ' . self::LENGTH . ' characters for each word.';
            }
        }

        return parent::problem($value, $record);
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
        return '<div class="dk-words" data-control data-value="' . $this->json((array) $value) . '" data-suggestions="' . $this->json($this->suggestions) . '"' . $this->attributes(['data-separator' => $this->separator, 'data-most' => $this->most]) . '>'
            . '<input type="text" autocomplete="off"' . $this->attributes(['placeholder' => $this->placeholder !== '' ? $this->placeholder : 'Type and press Enter', 'maxlength' => self::LENGTH]) . "{$attributes}></div>";
    }
}
