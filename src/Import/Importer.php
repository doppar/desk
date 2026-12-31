<?php

namespace Doppar\Desk\Import;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Log;

final class Importer
{
    use ChangesRecords;

    public const KEY = '@key';

    private readonly Form $form;

    private readonly FormWriter $writer;

    private readonly bool $mayAdd;

    private readonly bool $mayUpdate;

    /**
     * @param Resource $resource
     * @param Access $access
     */
    public function __construct(
        private readonly Resource $resource,
        private readonly Access $access,
    ) {
        $this->form = $resource->getForm();
        $this->writer = new FormWriter($this->form, true, $resource, 'Import');
        $this->mayAdd = $access->allows($resource, 'create');
        $this->mayUpdate = $access->allows($resource, 'update');
    }

    /**
     * Determine if the current user can import rows
     *
     * @param Resource $resource
     * @param Access $access
     * @return bool
     */
    public static function isOffered(Resource $resource, Access $access): bool
    {
        return !($resource instanceof RelatedResource && $resource->isSingle())
            && !$resource->getForm()->isEmpty()
            && $resource->getGrid()->isImportable()
            && $access->allows($resource, 'import')
            && ($access->allows($resource, 'create') || $access->allows($resource, 'update'));
    }

    /**
     * Get the fields that a file can fill
     *
     * @return array<string, Field>
     */
    public function fields(): array
    {
        $offered = [
            ...($this->mayAdd ? $this->form->getFieldsFor(true) : []),
            ...($this->mayUpdate ? $this->form->getFieldsFor(false) : []),
        ];

        return array_filter($offered, static fn(Field $field): bool => $field->isImportable());
    }

    /**
     * Get the ways to find a row that is here already
     *
     * @return array<string, string>
     */
    public function ways(): array
    {
        $unique = $this->mayUpdate ? array_filter($this->fields(), static fn(Field $field): bool => $field->isUnique()) : [];

        return [
            ...($this->mayAdd ? ['' => Words::of('Add every line as a new row')] : []),
            ...($this->mayUpdate ? [self::KEY => Words::of('Update the row with the same :field', ['field' => $this->keyLabel()])] : []),
            ...array_map(static fn(Field $field): string => Words::of('Update the row with the same :field', ['field' => Words::inside($field->getLabel())]), $unique),
        ];
    }

    /**
     * Describe the fields, each with the column that fits it best
     *
     * @param list<string> $columns
     * @return list<array{name: string, label: string, required: bool, column: int|null}>
     */
    public function describe(array $columns): array
    {
        $known = array_map(self::simple(...), $columns);
        $fields = [];

        foreach ($this->names() as $name => $names) {
            $column = null;

            foreach ($names as $candidate) {
                $column ??= array_search(self::simple($candidate), $known, true);
                $column = $column === false ? null : $column;
            }

            if ($column !== null) {
                unset($known[$column]);
            }

            $field = $this->fields()[$name] ?? null;
            $fields[] = [
                'name' => $name,
                'label' => $field?->getLabel() ?? $this->keyLabel(),
                'required' => $field?->isRequired(true) ?? true,
                'column' => $column,
            ];
        }

        return $fields;
    }

    /**
     * Check or save one line of the file
     *
     * @param array<int, string> $cells
     * @param array<string, int> $map
     * @param string $by
     * @param bool $isSaved
     * @return string
     * @throws InvalidLine
     */
    public function handle(array $cells, array $map, string $by, bool $isSaved): string
    {
        $fields = $this->fields();
        $input = [];
        $problems = [];

        foreach (array_intersect_key($map, $fields) as $name => $column) {
            $text = trim($cells[$column] ?? '');

            if ($text === '') {
                continue;
            }

            try {
                $input[$name] = $fields[$name]->import($text);
            } catch (\InvalidArgumentException $exception) {
                $problems[$name] = $exception->getMessage();
            }
        }

        try {
            if (isset($problems[$by])) {
                throw new InvalidForm($problems);
            }

            $record = $this->find($by, trim($cells[$map[$by] ?? -1] ?? ''), $input);

            if ($record === null && !$this->mayAdd) {
                throw new InvalidLine($by === self::KEY ? Words::of('There is no :field in this line.', ['field' => $this->keyLabel()]) : Words::of('There is no row to update.'));
            }

            if ($record !== null && !$this->access->allows($this->resource, 'update', $record)) {
                throw new InvalidLine(Words::of('You may not change this row.'));
            }

            if ($input === [] && $problems === []) {
                throw new InvalidLine(Words::of('There is nothing to import in this line.'));
            }

            $isNew = $record === null;
            $record ??= $this->resource->newRecord();
            $created = $this->resource instanceof RelatedResource ? $this->resource->link(...) : null;
            $isSaved && $problems === [] ? $this->writer->save($record, $input, created: $created) : $this->writer->verify($record, $input);

            if ($problems !== []) {
                throw new InvalidForm($problems);
            }

            return $isNew ? 'added' : 'updated';
        } catch (InvalidForm $exception) {
            throw new InvalidLine($this->explain([...$exception->errors, ...$problems]), 0, $exception);
        } catch (InvalidLine $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            throw new InvalidLine($this->refusal($exception), 0, $exception);
        } catch (\Throwable $exception) {
            Log::error($exception->getMessage());

            throw new InvalidLine(Words::of('This line could not be saved.'), 0, $exception);
        }
    }

    /**
     * Find the row that a line stands for, or nothing when it is a new one
     *
     * @param string $by
     * @param string $text
     * @param array<string, mixed> $input
     * @return Model|null
     */
    private function find(string $by, string $text, array $input): ?Model
    {
        if ($by === '' || $text === '') {
            return null;
        }

        $query = $this->resource->records();
        $grid = new GridQuery($this->resource, $this->resource->getGrid());

        if ($by === self::KEY) {
            try {
                $record = $query->where($grid->keyName(), $grid->castKey($text))->first();
            } catch (\RuntimeException) {
                $record = null;
            }

            return $record instanceof Model ? $record : throw new InvalidLine(Words::of('There is no row with the :field :value.', ['field' => $this->keyLabel(), 'value' => $text]));
        }

        $field = $this->fields()[$by];
        $value = $field->read($input[$by] ?? '');
        $record = is_string($value) ? $query->where($by, $field->parse($value))->first() : null;

        return $record instanceof Model ? $record : null;
    }

    /**
     * Write what is wrong with a line
     *
     * @param array<string, string> $errors
     * @return string
     */
    private function explain(array $errors): string
    {
        $fields = $this->form->getFields();

        $lines = [];

        foreach ($errors as $name => $problem) {
            $label = isset($fields[$name]) ? $fields[$name]->getLabel() : '';
            $isNamed = $label === '' || str_contains(mb_strtolower($problem), mb_strtolower($label));
            $lines[] = ($isNamed ? '' : "{$label}: ") . rtrim($problem, '.') . '.';
        }

        return implode(' ', $lines);
    }

    /**
     * Get the titles that a column for each field may have
     *
     * @return array<string, list<string>>
     */
    private function names(): array
    {
        $columns = $this->resource->getGrid()->getColumns();
        $names = $this->mayUpdate ? [self::KEY => [$this->resource->newEntity()->getKeyName(), $this->keyLabel()]] : [];

        foreach ($this->fields() as $name => $field) {
            $shown = array_filter($columns, static fn(Column $column): bool => $column->counts() === null && in_array($name, [$column->getName(), $column->relation()], true));
            $labels = array_map(static fn(Field|Column $part): \Closure => $part->getLabel(...), [$field, ...array_values($shown)]);
            $names[$name] = [$name, ...array_map(static fn(\Closure $label): string => $label(), $labels), ...array_map(Words::untranslated(...), $labels)];
        }

        return $names;
    }

    /**
     * Get the name of the key that people know from the grid
     *
     * @return string
     */
    private function keyLabel(): string
    {
        $name = $this->resource->newEntity()->getKeyName();

        return $name === 'id' ? 'ID' : ($this->resource->getGrid()->getColumns()[$name] ?? null)?->getLabel() ?? $name;
    }

    /**
     * Write a title without what people write differently
     *
     * @param string $name
     * @return string
     */
    private static function simple(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }
}
