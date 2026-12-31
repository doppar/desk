<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class RepeaterField extends Field
{
    /**
     * @var array<string, Field>
     */
    protected array $fields = [];

    protected int $least = 0;

    protected ?int $most = null;

    protected string $item = 'Item';

    protected ?string $title = null;

    /**
     * Set the fields of every item
     *
     * @param list<Field> $fields
     * @return static
     */
    public function fields(array $fields): static
    {
        $this->fields = [];

        foreach ($fields as $field) {
            if (!$field->isRepeatable() || $field->isUnique()) {
                throw new \LogicException("The field \"{$field->getName()}\" cannot be a part of \"{$this->name}\", because its value has no place of its own in the database.");
            }

            if ($field->isLocked()) {
                throw new \LogicException("The field \"{$field->getName()}\" cannot be locked inside \"{$this->name}\", because items have nothing to compare its value with. Lock \"{$this->name}\" instead.");
            }

            if (!$field->isSaved()) {
                throw new \LogicException("The field \"{$field->getName()}\" has to be saved, because \"{$this->name}\" saves its items as a whole.");
            }

            $this->fields[$field->getName()] = $field;
        }

        return $this;
    }

    /**
     * Set the lowest and the highest number of items
     *
     * @param int $least
     * @param int|null $most
     * @return static
     */
    public function between(int $least, ?int $most = null): static
    {
        $this->least = $least;
        $this->most = $most;

        return $this;
    }

    /**
     * Set what one item is called, and the field that names it
     *
     * @param string $name
     * @param string|null $field
     * @return static
     */
    public function item(string $name, ?string $field = null): static
    {
        $this->item = mb_ucfirst($name);
        $this->title = $field;

        return $this;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'repeater';
    }

    /**
     * Determine if the field can be a part of a repeated group
     *
     * @return bool
     */
    public function isRepeatable(): bool
    {
        return false;
    }

    /**
     * Get the items of a row
     *
     * @param Model $record
     * @return string
     */
    public function value(Model $record): string
    {
        return $this->read(Json::decode($record->{$this->name}));
    }

    /**
     * Get the items a new row starts with
     *
     * @return string
     */
    public function initial(): string
    {
        return $this->read(Json::decode($this->default instanceof \Closure ? ($this->default)() : $this->default));
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        $items = [];

        foreach (is_array($input) ? $input : [] as $item) {
            if (is_array($item)) {
                $items[] = array_map(static fn(Field $field): string|array => $field->read($item[$field->getName()] ?? ''), $this->fields);
            }
        }

        return $items === [] ? '' : Json::encode($items);
    }

    /**
     * Bring back the rows of an unfinished form
     *
     * @param mixed $value
     * @return string
     */
    public function resume(mixed $value): string
    {
        return $this->read(Json::decode($value));
    }

    /**
     * Get what the browser needs to show a value
     *
     * @param string|list<string> $value
     * @return array<int|string, mixed>
     */
    public function state(string|array $value): array
    {
        return array_map(fn(array $item): array => array_map(
            static fn(Field $field): mixed => $field->state($item[$field->getName()]),
            $this->fields
        ), Json::decode($value));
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
        $items = array_values(Json::decode($value));
        $name = Words::of($this->item);

        if (count($items) < $this->least) {
            return $this->least === 1 ? Words::of('Add one :name.', ['name' => Words::inside($name)]) : Words::of('Add at least :count.', ['count' => $this->least]);
        }

        if ($this->most !== null && count($items) > $this->most) {
            return Words::of('Use at most :count.', ['count' => $this->most]);
        }

        foreach ($items as $index => $item) {
            foreach ($this->writer()->check(new ($record::class)(), $item) as $field => $problem) {
                return Words::of(':item :number, :field: :problem', [
                    'item' => $name,
                    'number' => $index + 1,
                    'field' => Words::inside($this->fields[$field]->getLabel()),
                    'problem' => $problem,
                ]);
            }
        }

        return null;
    }

    /**
     * Put the items in the row before it is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        $items = array_map(function (array $item): object {
            $shown = $this->writer()->shown($item);

            return (object) array_map(static function (Field $field) use ($item): mixed {
                $value = $item[$field->getName()];
                $parsed = is_array($value) ? $value : $field->parse($value);

                return $field instanceof NumberField && is_numeric($parsed) ? $parsed + 0 : $parsed;
            }, $shown);
        }, Json::decode($value));

        if ($items !== [] || !$isNew) {
            $this->put($record, $this->name, $items === [] ? null : Json::encode($items));
        }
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
        $blank = array_map(static fn(Field $field): mixed => $field->state($field->initial()), $this->fields);
        $fields = implode('', array_map(
            fn(Field $field): string => (clone $field)->locked($this->locked)->html($field->initial(), true),
            $this->fields
        ));

        return '<div class="dk-items" role="group" data-control data-state="' . $this->json($this->state($value)) . '" data-blank="' . $this->json((object) $blank) . '"' . $this->attributes([
            'data-item' => Words::of($this->item),
            'data-title' => $this->title,
            'data-least' => $this->least,
            'data-most' => $this->most,
            'data-locked' => $this->locked,
            'aria-labelledby' => "field-{$this->name}-label",
            'aria-describedby' => "field-{$this->name}-error",
        ]) . "><template>{$fields}</template></div>";
    }

    /**
     * Get what checks the fields of an item
     *
     * @return FormWriter
     */
    private function writer(): FormWriter
    {
        return new FormWriter((new Form())->fields(array_values($this->fields)));
    }

    /**
     * Determine if a file can fill the field
     *
     * @return bool
     */
    public function isImportable(): bool
    {
        return false;
    }

    /**
     * Get the text of a value for the history of a row, with a line for each part of an item
     *
     * @param string|list<string> $value
     * @return string
     */
    public function describe(string|array $value): string
    {
        $lines = [];

        foreach (array_values(Json::decode($value)) as $index => $item) {
            foreach ($this->fields as $name => $field) {
                $text = $field->describe($field->read($item[$name] ?? ''));
                $lines[] = Words::of($this->item) . ' ' . ($index + 1) . Words::of(', ') . "{$field->getLabel()}: {$text}";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Get what to fill in so that a row has an earlier value again
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return array<int|string, mixed>
     */
    public function revive(string|array $value, Model $record): array
    {
        return Json::decode($value);
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        $fields = array_filter($this->fields, static fn(Field $field): bool => $field->isShown());
        $rows = '';

        foreach (Json::decode($this->line($value)) as $item) {
            $rows .= '<tr>';

            foreach ($fields as $name => $field) {
                $part = $field->read($item[$name] ?? '');
                $rows .= '<td>' . ($part === '' || $part === [] ? '<span class="dk-empty">—</span>' : $field->display($part)) . '</td>';
            }

            $rows .= '</tr>';
        }

        $heads = implode('', array_map(static fn(Field $field): string => '<th>' . Text::escape($field->getLabel()) . '</th>', $fields));

        return $rows === '' || $heads === '' ? '' : "<div class=\"dk-list\"><table><thead><tr>{$heads}</tr></thead><tbody>{$rows}</tbody></table></div>";
    }

    /**
     * Determine if the value needs the whole width of its block
     *
     * @return bool
     */
    public function isWide(): bool
    {
        return true;
    }
}
