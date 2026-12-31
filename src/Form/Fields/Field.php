<?php

namespace Doppar\Desk\Form\Fields;

use Closure;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Overview\Entry;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

abstract class Field implements Entry
{
    use HasLabel;

    protected string $rules = '';

    protected bool $required = false;

    protected bool $unique = false;

    protected bool $nullable = true;

    protected bool $half = false;

    protected bool $locked = false;

    protected bool $saved = true;

    protected bool $shown = true;

    protected bool $copied = true;

    protected bool $onCreate = true;

    protected bool $onEdit = true;

    protected ?string $help = null;

    protected string $placeholder = '';

    protected mixed $default = null;

    /**
     * @var array{field: string, values: list<string>}|null
     */
    protected ?array $condition = null;

    /**
     * @param string $name
     */
    final public function __construct(protected string $name) {}

    /**
     * Create a field for a column of the table
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * Ask for a value
     *
     * @param bool $required
     * @return static
     */
    public function required(bool $required = true): static
    {
        $this->required = $required;

        return $this;
    }

    /**
     * Check the value with validation rules
     *
     * @param string $rules
     * @return static
     */
    public function rules(string $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * Refuse a value that another row has
     *
     * @param bool $unique
     * @return static
     */
    public function unique(bool $unique = true): static
    {
        $this->unique = $unique;

        return $this;
    }

    /**
     * Set the line under the field
     *
     * @param string $help
     * @return static
     */
    public function help(string $help): static
    {
        $this->help = $help;

        return $this;
    }

    /**
     * Set the text of an empty field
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
     * Get the text to show while the field is empty
     *
     * @param string $usual
     * @return string
     */
    protected function getPlaceholder(string $usual = ''): string
    {
        return Words::of($this->placeholder === '' ? $usual : $this->placeholder);
    }

    /**
     * Store an empty text when nothing is filled in, for a column that cannot be null
     *
     * @return static
     */
    public function notNull(): static
    {
        $this->nullable = false;

        return $this;
    }

    /**
     * Set the value of a new row, or a callback that gets it
     *
     * @param mixed $default
     * @return static
     */
    public function default(mixed $default): static
    {
        $this->default = $default;

        return $this;
    }

    /**
     * Take half of the width, so that two fields share a line
     *
     * @param bool $half
     * @return static
     */
    public function half(bool $half = true): static
    {
        $this->half = $half;

        return $this;
    }

    /**
     * Show the value without letting people change it
     *
     * @param bool $locked
     * @return static
     */
    public function locked(bool $locked = true): static
    {
        $this->locked = $locked;

        return $this;
    }

    /**
     * Check the value without saving it, so the field needs no column
     *
     * @return static
     */
    public function notSaved(): static
    {
        $this->saved = false;

        return $this;
    }

    /**
     * Leave the field out of the page that shows a row
     *
     * @return static
     */
    public function notShown(): static
    {
        $this->shown = false;

        return $this;
    }

    /**
     * Leave the value behind when a row is duplicated
     *
     * @return static
     */
    public function notCopied(): static
    {
        $this->copied = false;

        return $this;
    }

    /**
     * Offer the field for a new row only
     *
     * @return static
     */
    public function onlyOnCreate(): static
    {
        $this->onEdit = false;

        return $this;
    }

    /**
     * Offer the field for a row that exists only
     *
     * @return static
     */
    public function onlyOnEdit(): static
    {
        $this->onCreate = false;

        return $this;
    }

    /**
     * Show the field while another one has one of these values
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
     * Get the validation rules
     *
     * @return string
     */
    public function getRules(): string
    {
        return $this->rules;
    }

    /**
     * Get what another field has to be for this one to show
     *
     * @return array{field: string, values: list<string>}|null
     */
    public function getCondition(): ?array
    {
        return $this->condition;
    }

    /**
     * Determine if a value is needed
     *
     * @param bool $isNew
     * @return bool
     */
    public function isRequired(bool $isNew): bool
    {
        return $this->required || in_array('required', explode('|', $this->rules), true);
    }

    /**
     * Determine if the value has to differ from that of other rows
     *
     * @return bool
     */
    public function isUnique(): bool
    {
        return $this->unique || preg_match('/(^|\|)unique(:|\||$)/', $this->rules) === 1;
    }

    /**
     * Determine if the value is shown but never changed
     *
     * @return bool
     */
    public function isLocked(): bool
    {
        return $this->locked;
    }

    /**
     * Determine if the value goes to the database
     *
     * @return bool
     */
    public function isSaved(): bool
    {
        return $this->saved;
    }

    /**
     * Determine if the field is in the form of a new row, or in that of one that exists
     *
     * @param bool $isNew
     * @return bool
     */
    public function isOffered(bool $isNew): bool
    {
        return $isNew ? $this->onCreate : $this->onEdit;
    }

    /**
     * Determine if the value is a list
     *
     * @return bool
     */
    public function isList(): bool
    {
        return false;
    }

    /**
     * Determine if the field can be a part of a repeated group
     *
     * @return bool
     */
    public function isRepeatable(): bool
    {
        return true;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'text';
    }

    /**
     * Get the value of a row in the form that the browser sends
     *
     * @param Model $record
     * @return string|list<string>
     */
    public function value(Model $record): string|array
    {
        return $this->read(Text::plain($record->{$this->name}));
    }

    /**
     * Get the value a new row starts with
     *
     * @return string|list<string>
     */
    public function initial(): string|array
    {
        $default = $this->default instanceof Closure ? ($this->default)() : $this->default;

        return $this->read(is_array($default) ? array_map(Text::plain(...), $default) : Text::plain($default));
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string|list<string>
     */
    public function read(mixed $input): string|array
    {
        return is_scalar($input) ? trim(str_replace(["\r\n", "\r"], "\n", Text::plain($input))) : '';
    }

    /**
     * Get what the browser needs to show a value
     *
     * @param string|list<string> $value
     * @return mixed
     */
    public function state(string|array $value): mixed
    {
        return $value;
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
        return null;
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
     * Put the value in the row before it is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        $parsed = $this->parse(is_array($value) ? implode(',', $value) : $value) ?? ($this->nullable ? null : '');

        if ($parsed !== null || !$isNew) {
            $this->put($record, $this->name, $parsed);
        }
    }

    /**
     * Store what needs the key of the row, after it is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @return void
     */
    public function store(Model $record, string|array $value): void {}

    /**
     * Get the HTML of the field
     *
     * @param string|list<string> $value
     * @param bool $isNew
     * @return string
     */
    public function html(string|array $value, bool $isNew): string
    {
        $id = 'field-' . $this->name;
        $condition = $this->condition === null ? '' : ' data-when="' . $this->json($this->condition) . '"';
        $mark = $this->isRequired($isNew) && !$this->locked ? '<i class="dk-entry__mark" title="' . Text::escape(Words::of('Required')) . '">*</i>' : '';
        $text = $this->hint($isNew);
        $help = $text === null ? '' : "<p class=\"dk-entry__help\" id=\"{$id}-help\">" . Text::escape($text) . '</p>';
        $describedBy = "{$id}-error" . ($help === '' ? '' : " {$id}-help");

        return '<div class="dk-entry' . ($this->half ? ' dk-entry--half' : '') . '" data-field="' . Text::escape($this->name) . '" data-type="' . $this->type() . '" data-label="' . Text::escape($this->getLabel()) . "\"{$condition}>"
            . "<label class=\"dk-entry__label\" id=\"{$id}-label\" for=\"{$id}\">" . Text::escape($this->getLabel()) . "{$mark}</label>"
            . $this->control($value, $this->attributes([
                'id' => $id,
                'aria-describedby' => $describedBy,
                'aria-required' => $mark === '' ? null : 'true',
                'disabled' => $this->locked,
            ]))
            . "<p class=\"dk-entry__error\" id=\"{$id}-error\" hidden></p>{$help}</div>";
    }

    /**
     * Get the text under the field
     *
     * @param bool $isNew
     * @return string|null
     */
    protected function hint(bool $isNew): ?string
    {
        return $this->help === null ? null : Words::of($this->help);
    }

    /**
     * Get the HTML of the part that people fill in
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    abstract protected function control(string|array $value, string $attributes): string;

    /**
     * Get a line of text for an input
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function line(string|array $value): string
    {
        return is_array($value) ? implode(', ', $value) : $value;
    }

    /**
     * Turn names and values into the attributes of an HTML element
     *
     * @param array<string, scalar|null> $attributes
     * @return string
     */
    protected function attributes(array $attributes): string
    {
        $html = '';

        foreach ($attributes as $name => $value) {
            $html .= match (true) {
                $value === null, $value === false, $value === '' => '',
                $value === true => " {$name}",
                default => " {$name}=\"" . Text::escape($value) . '"',
            };
        }

        return $html;
    }

    /**
     * Get data for an attribute of an HTML element
     *
     * @param mixed $data
     * @return string
     */
    protected function json(mixed $data): string
    {
        return Text::escape(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
    }

    /**
     * Set a column of a row that may be written
     *
     * @param Model $record
     * @param string $column
     * @param mixed $value
     * @return void
     */
    protected function put(Model $record, string $column, mixed $value): void
    {
        if (!$record->isCreatable($column)) {
            throw new \LogicException("Add \"{$column}\" to the creatable attributes of " . $record::class . ' to use it in a form.');
        }

        $record->{$column} = $value;
    }

    /**
     * Determine if a file can fill the field
     *
     * @return bool
     */
    public function isImportable(): bool
    {
        return $this->saved && !$this->locked;
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return mixed
     * @throws \InvalidArgumentException
     */
    public function import(string $text): mixed
    {
        return $text;
    }

    /**
     * Get the text of a value for the history of a row
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        return $this->isList() ? Words::list($this->items((array) $value)) : $this->line($value);
    }

    /**
     * Get the text of each part of a value that is a list
     *
     * @param list<string> $values
     * @return list<string>
     */
    public function items(array $values): array
    {
        return $values;
    }

    /**
     * Get what to fill in so that a row has an earlier value again, or null when that is not possible any more
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|array<int|string, mixed>|null
     */
    public function revive(string|array $value, Model $record): string|array|null
    {
        return $value;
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
        $value = $this->value($record);

        return $value === '' || $value === [] ? '' : $this->display($value);
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        return Text::escape($this->describe($value));
    }

    /**
     * Get the HTML that shows a value before it is saved, or nothing when there is no value
     *
     * @param string|list<string> $value
     * @return string
     */
    public function preview(string|array $value): string
    {
        return $value === '' || $value === [] ? '' : $this->display($value);
    }

    /**
     * Determine if an unfinished form keeps the value
     *
     * @return bool
     */
    public function isDrafted(): bool
    {
        return !$this->locked;
    }

    /**
     * Bring back the value of an unfinished form, or an empty one when it does not work any more
     *
     * @param mixed $value
     * @return string|list<string>
     */
    public function resume(mixed $value): string|array
    {
        return $this->read($value);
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

    /**
     * Determine if the page of a row shows the field
     *
     * @return bool
     */
    public function isShown(): bool
    {
        return $this->shown && $this->saved;
    }

    /**
     * Determine if the copy of a row takes the value over
     *
     * @return bool
     */
    public function isCopied(): bool
    {
        return $this->copied;
    }

    /**
     * Get the value that the copy of a row starts with
     *
     * @param Model $original
     * @return string|list<string>
     */
    public function copy(Model $original): string|array
    {
        return $this->isUnique() ? $this->initial() : $this->value($original);
    }
}
