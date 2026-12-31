<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

class Step
{
    protected ?string $description = null;

    protected ?string $icon = null;

    /**
     * @var list<Field>
     */
    protected array $fields = [];

    /**
     * @var list<Section>
     */
    protected array $sections = [];

    /**
     * @var array{field: string, values: list<string>}|null
     */
    protected ?array $condition = null;

    protected bool $built = false;

    /**
     * @param string $title
     */
    final public function __construct(protected string $title) {}

    /**
     * Create a step
     *
     * @param string $title
     * @return static
     */
    public static function make(string $title): static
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
     * Set the icon
     *
     * @param string $icon
     * @return static
     */
    public function icon(string $icon): static
    {
        $this->icon = $icon;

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
     * Set the sections of a step that has several parts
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
     * Show the step while a field of an earlier step has one of these values
     *
     * @param string $field
     * @param mixed $values
     * @return static
     */
    public function when(string $field, mixed $values): static
    {
        $this->condition = Section::condition($field, $values);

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
     * Get what a field of an earlier step has to be for this step to show
     *
     * @return array{field: string, values: list<string>}|null
     */
    public function getCondition(): ?array
    {
        return $this->condition;
    }

    /**
     * Get the sections, where the fields of a simple step share one
     *
     * @return list<Section>
     */
    public function getSections(): array
    {
        if ($this->built) {
            return $this->sections;
        }

        $this->built = true;

        if ($this->fields !== []) {
            $section = Section::make($this->title)->fields($this->fields);
            $this->sections = [$this->description === null ? $section : $section->description($this->description), ...$this->sections];
        }

        if ($this->condition !== null) {
            foreach ($this->sections as $section) {
                $section->when($this->condition['field'], $this->condition['values']);
            }
        }

        return $this->sections;
    }

    /**
     * Get the names of the fields
     *
     * @return list<string>
     */
    public function getNames(): array
    {
        return array_merge(...array_map(
            static fn(Section $section): array => array_map(static fn(Field $field): string => $field->getName(), $section->getFields()),
            $this->getSections()
        ));
    }

    /**
     * Get the HTML of the button that opens the step
     *
     * @param string $key
     * @param bool $isFirst
     * @return string
     */
    public function tab(string $key, bool $isFirst): string
    {
        $icon = $this->icon === null ? '' : Icon::svg($this->icon);

        return "<li><button type=\"button\" data-dk-step=\"{$key}\"" . ($isFirst ? ' aria-current="step"' : '') . '>'
            . "<i class=\"dk-steps__mark\">{$icon}" . Icon::svg('check') . '</i><span>' . Text::escape($this->getTitle()) . '</span></button></li>';
    }
}
