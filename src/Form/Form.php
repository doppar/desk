<?php

namespace Doppar\Desk\Form;

use Closure;
use Doppar\Desk\Form\Fields\Field;
use Phaseolies\Database\Entity\Model;

class Form
{
    /**
     * @var list<Section>
     */
    protected array $sections = [];

    protected ?string $modal = null;

    protected ?Closure $saving = null;

    protected ?Closure $saved = null;

    protected ?Closure $copied = null;

    /**
     * Set the fields of a form without sections
     *
     * @param list<Field> $fields
     * @return static
     */
    public function fields(array $fields): static
    {
        return $this->sections([Section::make()->fields($fields)]);
    }

    /**
     * Set the sections
     *
     * @param list<Section> $sections
     * @return static
     */
    public function sections(array $sections): static
    {
        $this->sections = $sections;

        return $this;
    }

    /**
     * Open the form in a modal on top of the grid instead of on a page of its own
     *
     * @param string $size
     * @return static
     */
    public function modal(string $size = 'sm'): static
    {
        if (!in_array($size, ['sm', 'lg', 'xl'], true)) {
            throw new \InvalidArgumentException("The size of a modal is \"sm\", \"lg\" or \"xl\", not \"{$size}\".");
        }

        $this->modal = $size;

        return $this;
    }

    /**
     * Change a row before it is saved, such as to set its owner
     *
     * @param Closure(Model, bool): mixed $saving
     * @return static
     */
    public function saving(Closure $saving): static
    {
        $this->saving = $saving;

        return $this;
    }

    /**
     * Do something after a row is saved, before the change becomes final
     *
     * @param Closure(Model, bool): mixed $saved
     * @return static
     */
    public function saved(Closure $saved): static
    {
        $this->saved = $saved;

        return $this;
    }

    /**
     * Do something after a row is duplicated, such as to copy what the form does not show
     *
     * @param Closure(Model, Model): mixed $copied
     * @return static
     */
    public function copied(Closure $copied): static
    {
        $this->copied = $copied;

        return $this;
    }

    /**
     * Get the sections
     *
     * @return list<Section>
     */
    public function getSections(): array
    {
        return $this->sections;
    }

    /**
     * Get the size of the modal, or null when the form has a page of its own
     *
     * @return string|null
     */
    public function getModal(): ?string
    {
        return $this->modal;
    }

    /**
     * Get the fields by name
     *
     * @return array<string, Field>
     */
    public function getFields(): array
    {
        $fields = [];

        foreach ($this->sections as $section) {
            foreach ($section->getFields() as $field) {
                $fields[$field->getName()] = $field;
            }
        }

        return $fields;
    }

    /**
     * Get the fields of a new row, or of one that exists
     *
     * @param bool $isNew
     * @return array<string, Field>
     */
    public function getFieldsFor(bool $isNew): array
    {
        return array_filter($this->getFields(), static fn(Field $field): bool => $field->isOffered($isNew));
    }

    /**
     * Determine if there is nothing to fill in
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->getFields() === [];
    }

    /**
     * Run the callback that comes before a row is saved
     *
     * @param Model $record
     * @param bool $isNew
     * @return void
     */
    public function beforeSave(Model $record, bool $isNew): void
    {
        if ($this->saving !== null) {
            ($this->saving)($record, $isNew);
        }
    }

    /**
     * Run the callback that comes after a row is saved
     *
     * @param Model $record
     * @param bool $isNew
     * @return void
     */
    public function afterSave(Model $record, bool $isNew): void
    {
        if ($this->saved !== null) {
            ($this->saved)($record, $isNew);
        }
    }

    /**
     * Run the callback that comes after the copy of a row is saved
     *
     * @param Model $copy
     * @param Model $original
     * @return void
     */
    public function afterCopy(Model $copy, Model $original): void
    {
        if ($this->copied !== null) {
            ($this->copied)($copy, $original);
        }
    }
}
