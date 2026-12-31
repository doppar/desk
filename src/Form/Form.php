<?php

namespace Doppar\Desk\Form;

use Closure;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class Form
{
    /**
     * @var list<Section>
     */
    protected array $sections = [];

    /**
     * @var list<Step>
     */
    protected array $steps = [];

    protected bool $review = false;

    protected ?bool $drafts = null;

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
        $this->steps = [];

        return $this;
    }

    /**
     * Split the form into steps that people fill in one after the other
     *
     * @param list<Step> $steps
     * @return static
     */
    public function steps(array $steps): static
    {
        $names = [];

        foreach ($steps as $step) {
            $condition = $step->getCondition();

            if ($condition !== null && !in_array($condition['field'], $names, true)) {
                throw new \LogicException("The step \"{$step->getTitle()}\" depends on \"{$condition['field']}\", which is not in a step before it.");
            }

            $names = [...$names, ...$step->getNames()];
        }

        $this->steps = $steps;
        $this->sections = [];

        return $this;
    }

    /**
     * End the steps of a new row with a page that shows everything once more
     *
     * @param bool $review
     * @return static
     */
    public function review(bool $review = true): static
    {
        $this->review = $review;

        return $this;
    }

    /**
     * Keep an unfinished new row for later, which a form with steps does by itself
     *
     * @param bool $drafts
     * @return static
     */
    public function drafts(bool $drafts = true): static
    {
        $this->drafts = $drafts;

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
     * Leave out fields that the panel fills in itself
     *
     * @param array<int, string> $names
     * @return static
     */
    public function without(array $names): static
    {
        foreach ($names === [] ? [] : $this->getSections() as $section) {
            $section->fields(array_values(array_filter($section->getFields(), static fn(Field $field): bool => !in_array($field->getName(), $names, true))));
        }

        return $this;
    }

    /**
     * Get the sections
     *
     * @return list<Section>
     */
    public function getSections(): array
    {
        return $this->steps === []
            ? $this->sections
            : array_merge(...array_map(static fn(Step $step): array => $step->getSections(), $this->steps));
    }

    /**
     * Get the steps
     *
     * @return list<Step>
     */
    public function getSteps(): array
    {
        return $this->steps;
    }

    /**
     * Determine if an unfinished new row is kept for later
     *
     * @return bool
     */
    public function isDrafted(): bool
    {
        return $this->drafts ?? $this->steps !== [];
    }

    /**
     * Get what other fields have to be for a field to show
     *
     * @return array<string, list<array{field: string, values: list<string>}>>
     */
    public function getConditions(): array
    {
        $conditions = [];

        foreach ($this->getSections() as $section) {
            foreach ($section->getFields() as $field) {
                $own = $field->getCondition();
                $conditions[$field->getName()] = [...$section->getConditions(), ...($own === null ? [] : [$own])];
            }
        }

        return array_filter($conditions);
    }

    /**
     * Get the names of the fields that decide if others show
     *
     * @return list<string>
     */
    public function getDecidingFields(): array
    {
        return array_values(array_unique(array_column(array_merge(...array_values($this->getConditions())), 'field')));
    }

    /**
     * Get the HTML of the form in one column, with its steps when it has any
     *
     * @param array<string, string|list<string>> $values
     * @param bool $isNew
     * @return string
     */
    public function html(array $values, bool $isNew): string
    {
        if ($this->steps === []) {
            return $this->join($this->sections, $values, $isNew);
        }

        $tabs = '';
        $panels = '';

        foreach ($this->steps as $index => $step) {
            $html = $this->join($step->getSections(), $values, $isNew);

            if ($html !== '') {
                $isFirst = $tabs === '';
                $tabs .= $step->tab((string) $index, $isFirst);
                $panels .= "<div class=\"dk-step\" data-dk-panel=\"{$index}\"" . ($isFirst ? '' : ' hidden') . ">{$html}</div>";
            }
        }

        if ($this->review && $isNew && $tabs !== '') {
            $tabs .= Step::make('Review')->icon('list')->tab('review', false);
            $panels .= '<div class="dk-step" data-dk-panel="review" hidden></div>';
        }

        return $tabs === '' ? '' : '<nav class="dk-steps" data-dk-steps aria-label="' . Text::escape(Words::of('Steps')) . "\"><p data-dk-now role=\"status\"></p><ol>{$tabs}</ol></nav>{$panels}";
    }

    /**
     * Get the HTML of sections, with those beside the form at the end
     *
     * @param list<Section> $sections
     * @param array<string, string|list<string>> $values
     * @param bool $isNew
     * @return string
     */
    private function join(array $sections, array $values, bool $isNew): string
    {
        usort($sections, static fn(Section $one, Section $other): int => $one->isAside() <=> $other->isAside());

        return implode('', array_map(static fn(Section $section): string => $section->html($values, $isNew), $sections));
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

        foreach ($this->getSections() as $section) {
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
