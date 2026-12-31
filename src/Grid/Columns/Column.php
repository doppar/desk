<?php

namespace Doppar\Desk\Grid\Columns;

use Closure;
use Doppar\Desk\Form\FieldSanitizer;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Grid\Concerns\HasTotals;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Overview\Entry;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

abstract class Column implements Entry
{
    use HasLabel;
    use HasTotals;

    protected bool $sortable = false;

    protected bool $searchable = false;

    protected bool $hidden = false;

    protected bool $filterable = false;

    protected string $align = 'start';

    protected ?string $width = null;

    protected string $placeholder = '—';

    protected ?Closure $using = null;

    protected string|Closure|null $description = null;

    protected ?Closure $url = null;

    protected ?string $rules = null;

    protected ?Closure $exporting = null;

    protected ?Closure $adjustFilter = null;

    /**
     * @param string $name
     */
    final public function __construct(protected string $name) {}

    /**
     * Create a column, such as "title" or "user.name"
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * Let people sort the grid by this column
     *
     * @param bool $sortable
     * @return static
     */
    public function sortable(bool $sortable = true): static
    {
        $this->sortable = $sortable;

        return $this;
    }

    /**
     * Search this column for the words that are typed without a filter
     *
     * @param bool $searchable
     * @return static
     */
    public function searchable(bool $searchable = true): static
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * Add a filter for this column, which the callback can adjust
     *
     * @param Closure(Filter): mixed|null $adjust
     * @return static
     */
    public function filterable(?Closure $adjust = null): static
    {
        $this->filterable = true;
        $this->adjustFilter = $adjust;

        return $this;
    }

    /**
     * Hide the column until somebody turns it on
     *
     * @param bool $hidden
     * @return static
     */
    public function hidden(bool $hidden = true): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    /**
     * Align the values to the "start", "center" or "end"
     *
     * @param string $align
     * @return static
     */
    public function align(string $align): static
    {
        $this->align = $align;

        return $this;
    }

    /**
     * Set the width, such as "120px"
     *
     * @param string $width
     * @return static
     */
    public function width(string $width): static
    {
        $this->width = $width;

        return $this;
    }

    /**
     * Set the text for a row without a value
     *
     * @param string $placeholder
     * @return static
     */
    public function placeholder(string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Get the value from a callback
     *
     * @param Closure(Model): mixed $using
     * @return static
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * Show a second line from another column or from a callback
     *
     * @param string|Closure(Model): mixed $description
     * @return static
     */
    public function description(string|Closure $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Link the value to an address
     *
     * @param Closure(Model): ?string $url
     * @return static
     */
    public function url(Closure $url): static
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Let people change the value in the grid, checked by validation rules
     *
     * @param string $rules
     * @return static
     */
    public function editable(string $rules = ''): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * Determine if the grid can be sorted by this column
     *
     * @return bool
     */
    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /**
     * Determine if the column is searched
     *
     * @return bool
     */
    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * Determine if the column is hidden at first
     *
     * @return bool
     */
    public function isHidden(): bool
    {
        return $this->hidden;
    }

    /**
     * Determine if the value can be changed in the grid
     *
     * @return bool
     */
    public function isEditable(): bool
    {
        return $this->rules !== null && $this->relation() === null;
    }

    /**
     * Get the validation rules of the value
     *
     * @return string
     */
    public function getRules(): string
    {
        return $this->rules ?? '';
    }

    /**
     * Get the alignment
     *
     * @return string
     */
    public function getAlign(): string
    {
        return $this->align;
    }

    /**
     * Get the width
     *
     * @return string|null
     */
    public function getWidth(): ?string
    {
        return $this->width;
    }

    /**
     * Get the text people see
     *
     * @return string
     */
    public function getLabel(): string
    {
        return Words::of($this->label ?? Text::headline($this->relation() ?? $this->name));
    }

    /**
     * Get the relation the value comes from
     *
     * @return string|null
     */
    public function relation(): ?string
    {
        $dot = strrpos($this->name, '.');

        return $dot === false ? null : substr($this->name, 0, $dot);
    }

    /**
     * Get the name of the column in its table
     *
     * @return string
     */
    public function attribute(): string
    {
        $dot = strrpos($this->name, '.');

        return $dot === false ? $this->name : substr($this->name, $dot + 1);
    }

    /**
     * Get the relation whose rows are counted for this column
     *
     * @return string|null
     */
    public function counts(): ?string
    {
        return null;
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return 'text';
    }

    /**
     * Get the filter of this column
     *
     * @return Filter|null
     */
    public function filter(): ?Filter
    {
        if (!$this->filterable) {
            return null;
        }

        $filter = $this->newFilter()->label($this->getLabel())->named(Text::slug(Words::untranslated($this->getLabel(...))));

        if ($this->adjustFilter !== null) {
            ($this->adjustFilter)($filter);
        }

        return $filter;
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    abstract protected function newFilter(): Filter;

    /**
     * Get the value of a row
     *
     * @param Model $record
     * @return mixed
     */
    public function value(Model $record): mixed
    {
        if ($this->using !== null) {
            return ($this->using)($record);
        }

        return $this->read($record, $this->name);
    }

    /**
     * Get the HTML of a row
     *
     * @param Model $record
     * @return string
     */
    public function html(Model $record): string
    {
        $value = $this->value($record);
        $isEmpty = $value === null || $value === '' || $value === [];
        $html = $isEmpty ? '<span class="dk-empty">' . Text::escape($this->getPlaceholder()) . '</span>' : $this->format($value, $record);
        $url = $isEmpty || $this->url === null ? null : ($this->url)($record);

        if ($url !== null && preg_match('#^(https?://|mailto:|tel:|/(?!/))#i', $url) === 1) {
            $html = '<a class="dk-link" href="' . Text::escape($url) . '">' . $html . '</a>';
        }

        $description = $this->describe($record);

        return $description === '' ? $html : $html . '<small class="dk-cell__more">' . Text::escape($description) . '</small>';
    }

    /**
     * Get the text to show for a row without a value
     *
     * @return string
     */
    public function getPlaceholder(): string
    {
        return Words::of($this->placeholder);
    }

    /**
     * Turn a value into HTML
     *
     * @param mixed $value
     * @param Model $record
     * @return string
     */
    protected function format(mixed $value, Model $record): string
    {
        return Text::escape(Text::plain($value));
    }

    /**
     * Describe how the value is changed in the browser
     *
     * @param Model $record
     * @return array<string, mixed>
     */
    public function editor(Model $record): array
    {
        return ['type' => 'text', 'value' => Text::plain($record->{$this->name})];
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return mixed
     */
    public function parse(string $value): mixed
    {
        return $value === '' ? null : $value;
    }

    /**
     * Get what is wrong with a new value
     *
     * @param string $value
     * @return string|null
     */
    public function problem(string $value): ?string
    {
        if ($this->rules === '') {
            return null;
        }

        return (new FieldSanitizer([$this->name => $value], [$this->name => (string) $this->rules], [$this->name => Words::inside($this->getLabel())]))->problems()[$this->name] ?? null;
    }

    /**
     * Get a small picture of a row as HTML, when the column has one
     *
     * @param Model $record
     * @return string|null
     */
    public function picture(Model $record): ?string
    {
        return null;
    }

    /**
     * Get the second line of a row
     *
     * @param Model $record
     * @return string
     */
    public function describe(Model $record): string
    {
        return match (true) {
            $this->description === null => '',
            is_string($this->description) => Text::plain($this->read($record, $this->description)),
            default => Text::plain(($this->description)($record)),
        };
    }

    /**
     * Read a path such as "user.name" from a row
     *
     * @param Model $record
     * @param string $path
     * @return mixed
     */
    protected function read(Model $record, string $path): mixed
    {
        $value = $record;

        foreach (explode('.', $path) as $key) {
            if (!is_object($value)) {
                return null;
            }

            $value = $value->{$key};
        }

        return $value;
    }

    /**
     * Get the value for a file from a callback instead of the row
     *
     * @param Closure(Model): mixed $exporting
     * @return static
     */
    public function exportUsing(Closure $exporting): static
    {
        $this->exporting = $exporting;

        return $this;
    }

    /**
     * Get the value for a file
     *
     * @param Model $record
     * @return mixed
     */
    public function export(Model $record): mixed
    {
        if ($this->exporting !== null) {
            return ($this->exporting)($record);
        }

        $value = $this->value($record);

        return $value === null || $value === '' || $value === [] ? '' : $this->plain($value);
    }

    /**
     * Turn a value into text, a number or a date for a file
     *
     * @param mixed $value
     * @return mixed
     */
    protected function plain(mixed $value): mixed
    {
        return match (true) {
            is_int($value), is_float($value), $value instanceof \DateTimeInterface => $value,
            is_iterable($value) => implode(', ', array_map(Text::plain(...), [...$value])),
            default => Text::plain($value),
        };
    }

    /**
     * Get the HTML that shows the value of a row, or nothing when there is no value
     *
     * @param Model $record
     * @param Presenter $presenter
     * @return string
     */
    public function show(Model $record, Presenter $presenter): string
    {
        return $this->html($record);
    }
    /**
     * Determine if the value needs the whole width of its block
     *
     * @return bool
     */
    public function isWide(): bool
    {
        return false;
    }
}
