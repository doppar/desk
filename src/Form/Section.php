<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Form\Fields\Field;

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
        return $this->title;
    }

    /**
     * Get the line under the title
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->description;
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
}
