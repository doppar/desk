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

        return "<section class=\"dk-section\">{$header}<div class=\"dk-section__fields\">{$fields}</div></section>";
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
