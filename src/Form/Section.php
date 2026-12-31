<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Overview\Block;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

class Section
{
    protected ?string $description = null;

    protected bool $aside = false;

    /**
     * @var list<Field>
     */
    protected array $fields = [];

    /**
     * @var list<array{field: string, values: list<string>}>
     */
    protected array $conditions = [];

    /**
     * @param string $title
     */
    final public function __construct(protected string $title = '') {}

    /**
     * Create a section
     *
     * @param string $title
     * @return static
     */
    public static function make(string $title = ''): static
    {
        return new static($title);
    }

    /**
     * Set the line under the title
     *
     * @param string $description
     * @return static
     */
    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Put the section in the column beside the form
     *
     * @param bool $aside
     * @return static
     */
    public function aside(bool $aside = true): static
    {
        $this->aside = $aside;

        return $this;
    }

    /**
     * Set the fields
     *
     * @param list<Field> $fields
     * @return static
     */
    public function fields(array $fields): static
    {
        $this->fields = $fields;

        return $this;
    }

    /**
     * Show the section while a field has one of these values
     *
     * @param string $field
     * @param mixed $values
     * @return static
     */
    public function when(string $field, mixed $values): static
    {
        $this->conditions[] = self::condition($field, $values);

        return $this;
    }

    /**
     * Describe what a field has to be for something else to show
     *
     * @param string $field
     * @param mixed $values
     * @return array{field: string, values: list<string>}
     */
    public static function condition(string $field, mixed $values): array
    {
        return ['field' => $field, 'values' => array_values(array_map(Text::plain(...), is_array($values) ? $values : [$values]))];
    }

    /**
     * Get what other fields have to be for this section to show
     *
     * @return list<array{field: string, values: list<string>}>
     */
    public function getConditions(): array
    {
        return $this->conditions;
    }

    /**
     * Get the title
     *
     * @return string
     */
    public function getTitle(): string
    {
        return Words::of($this->title);
    }

    /**
     * Get the line under the title
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->description === null ? null : Words::of($this->description);
    }

    /**
     * Get the fields
     *
     * @return list<Field>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Determine if the section is beside the form
     *
     * @return bool
     */
    public function isAside(): bool
    {
        return $this->aside;
    }

    /**
     * Get the HTML of the section, with the fields that have a value
     *
     * @param array<string, string|list<string>> $values
     * @param bool $isNew
     * @return string
     */
    public function html(array $values, bool $isNew): string
    {
        $fields = '';

        foreach ($this->fields as $field) {
            if (isset($values[$field->getName()])) {
                $fields .= $field->html($values[$field->getName()], $isNew);
            }
        }

        if ($fields === '') {
            return '';
        }

        $description = $this->description === null ? '' : '<p>' . Text::escape($this->getDescription()) . '</p>';
        $header = $this->title === '' ? '' : '<header><h2>' . Text::escape($this->getTitle()) . "</h2>{$description}</header>";

        $condition = $this->conditions === [] ? '' : ' data-whens="' . Text::escape(json_encode($this->conditions, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) . '"';

        return "<section class=\"dk-section\"{$condition}>{$header}<div class=\"dk-section__fields\">{$fields}</div></section>";
    }

    /**
     * Get an empty block with the same heading and place, for the page that shows a row
     *
     * @return Block
     */
    public function toBlock(): Block
    {
        $block = Block::make($this->title)->aside($this->aside);

        return $this->description === null ? $block : $block->description($this->description);
    }
}
