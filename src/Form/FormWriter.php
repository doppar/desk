<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\TakesFiles;
use Doppar\Desk\Pages\Setting;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

final class FormWriter
{
    use ChangesRecords;

    /**
     * @param Form $form
     * @param bool $onlySaved
     * @param Resource|null $resource
     * @param string $action
     */
    public function __construct(
        private readonly Form $form,
        private readonly bool $onlySaved = false,
        private readonly ?Resource $resource = null,
        private readonly string $action = '',
    ) {}

    /**
     * Save what somebody filled in
     *
     * Only the values this person changed are written, so what others changed meanwhile stays as it is.
     *
     * @param Model $record
     * @param array<string, mixed> $input
     * @param array<string, mixed> $versions
     * @param bool $force
     * @param \Closure(Model): mixed|null $created
     * @param \Closure(Model): mixed|null $prepare
     * @return Model
     * @throws InvalidForm
     * @throws ChangedMeanwhile
     */
    public function save(Model $record, array $input, array $versions = [], bool $force = false, ?\Closure $created = null, ?\Closure $prepare = null): Model
    {
        [$offered, $given, $changed, $stale] = $this->read($record, $input, $versions);
        $isNew = $record->getKey() === null;
        $stale = array_values(array_intersect_key($stale, $changed));

        if ($stale !== [] && !$force) {
            throw new ChangedMeanwhile($stale);
        }

        $locked = $isNew ? array_filter($offered, static fn(Field $field): bool => $field->isLocked()) : [];
        $written = array_filter([...$changed, ...$locked], static fn(Field $field): bool => $field->isSaved());
        $files = array_filter($written, static fn(Field $field): bool => $field instanceof TakesFiles);

        try {
            $this->follow($this->resource, $record, function () use ($record, $written, $given, $isNew, $created, $prepare): void {
                if ($prepare !== null) {
                    $prepare($record);
                }

                $this->write($record, $written, $given, $isNew);

                if ($isNew && $created !== null) {
                    $created($record);
                }
            }, $this->action);
        } catch (\Throwable $exception) {
            foreach ($files as $field) {
                $field->undo();
            }

            throw $exception;
        }

        foreach ($files as $field) {
            $field->keep($record);
        }

        return $record;
    }

    /**
     * Check what somebody filled in without saving it
     *
     * @param Model $record
     * @param array<string, mixed> $input
     * @return void
     * @throws InvalidForm
     */
    public function verify(Model $record, array $input): void
    {
        $this->read($record, $input, []);
    }

    /**
     * Read the values and find out which of them changed
     *
     * @param Model $record
     * @param array<string, mixed> $input
     * @param array<string, mixed> $versions
     * @return array{0: array<string, Field>, 1: array<string, string|list<string>>, 2: array<string, Field>, 3: array<string, string>}
     * @throws InvalidForm
     */
    private function read(Model $record, array $input, array $versions): array
    {
        $isNew = $record->getKey() === null;
        $offered = $this->form->getFieldsFor($isNew);
        $current = array_map(static fn(Field $field): string|array => $isNew ? $field->initial() : $field->value($record), $offered);
        $given = $current;
        $stale = [];

        foreach ($offered as $name => $field) {
            if ($field->isLocked() || !array_key_exists($name, $input)) {
                continue;
            }

            $value = $field->read($input[$name]);
            $seen = $isNew ? null : ($versions[$name] ?? null);

            if ($seen !== null && $this->hash($value) === $seen) {
                continue;
            }

            if ($seen !== null && $value !== $current[$name] && $this->hash($current[$name]) !== $seen) {
                $stale[$name] = $field->getLabel();
            }

            $given[$name] = $value;
        }

        $shown = array_filter($offered, fn(Field $field): bool => !$field->isLocked() && ($field->isSaved() || !$this->onlySaved) && $this->isShown($field, $offered, $given));
        $changed = array_filter($shown, static fn(Field $field, string $name): bool => $isNew || $given[$name] !== $current[$name], ARRAY_FILTER_USE_BOTH);
        $errors = $this->problems($record, $shown, $changed, $given);

        if ($errors !== []) {
            throw new InvalidForm($errors);
        }

        return [$offered, $given, $changed, $stale];
    }

    /**
     * Get a mark for every value of a row, to find out later which ones were changed
     *
     * @param Model $record
     * @return array<string, string>
     */
    public function versions(Model $record): array
    {
        return array_map(fn(Field $field): string => $this->hash($field->value($record)), $this->form->getFieldsFor(false));
    }

    /**
     * Get what is wrong with values that are not saved on their own, such as those of a repeated group
     *
     * @param Model $record
     * @param array<string, string|list<string>> $values
     * @return array<string, string>
     */
    public function check(Model $record, array $values): array
    {
        $shown = $this->shown($values);

        return $this->problems($record, $shown, $shown, $values);
    }

    /**
     * Get the fields that show, given their values
     *
     * @param array<string, string|list<string>> $values
     * @return array<string, Field>
     */
    public function shown(array $values): array
    {
        $fields = $this->form->getFields();

        return array_filter($fields, fn(Field $field): bool => $this->isShown($field, $fields, $values));
    }

    /**
     * Write the values to the database
     *
     * @param Model $record
     * @param array<string, Field> $fields
     * @param array<string, string|list<string>> $values
     * @param bool $isNew
     * @return void
     */
    private function write(Model $record, array $fields, array $values, bool $isNew): void
    {
        foreach ($fields as $name => $field) {
            $field->fill($record, $values[$name], $isNew);
        }

        $this->form->beforeSave($record, $isNew);

        if (!$record->save()) {
            throw new \RuntimeException(Words::of('This could not be saved.'));
        }

        foreach ($fields as $name => $field) {
            $field->store($record, $values[$name]);
        }

        $this->form->afterSave($record, $isNew);
    }

    /**
     * Get what is wrong with the values
     *
     * @param Model $record
     * @param array<string, Field> $shown
     * @param array<string, Field> $changed
     * @param array<string, string|list<string>> $values
     * @return array<string, string>
     */
    private function problems(Model $record, array $shown, array $changed, array $values): array
    {
        $isNew = $record->getKey() === null;
        $rules = [];

        foreach ($shown as $name => $field) {
            $own = (string) preg_replace('/(^|\|)(required|unique(:[^|]*)?)(?=\||$)/', '', $field->getRules());
            $rules[$name] = trim(($field->isRequired($isNew) ? 'required|' : '') . ltrim($own, '|'), '|');
        }

        $errors = (new FieldSanitizer(
            array_map(static fn(string|array $value): string => is_array($value) ? implode(',', $value) : $value, $values),
            array_filter($rules, static fn(string $rule): bool => $rule !== ''),
            array_map(static fn(Field $field): string => Words::inside($field->getLabel()), $shown)
        ))->problems();

        foreach ($changed as $name => $field) {
            $errors[$name] ??= $field->problem($values[$name], $record) ?? ($this->isTaken($field, $values[$name], $record) ? Words::of('This is already in use.') : null);
        }

        $sorted = [];

        foreach (array_keys($shown) as $name) {
            if (($errors[$name] ?? null) !== null) {
                $sorted[$name] = $errors[$name];
            }
        }

        return $sorted;
    }

    /**
     * Determine if another row has the value of a field that has to be unique
     *
     * @param Field $field
     * @param string|list<string> $value
     * @param Model $record
     * @return bool
     */
    private function isTaken(Field $field, string|array $value, Model $record): bool
    {
        if ($record instanceof Setting || !$field->isUnique() || !is_string($value) || $value === '') {
            return false;
        }

        $others = $record->newQuery()->withoutSoftDeleteScope()->where($field->getName(), $field->parse($value));

        if ($record->getKey() !== null) {
            $others->where($record->getKeyName(), '!=', $record->getKey());
        }

        return $others->exists();
    }

    /**
     * Get the fields that apply to a row, given its values
     *
     * @param Model $record
     * @return array<string, Field>
     */
    public function shownFor(Model $record): array
    {
        $fields = $this->form->getFieldsFor(false);
        $deciding = array_column(array_filter(array_map(static fn(Field $field): ?array => $field->getCondition(), $fields)), 'field');

        if ($deciding === []) {
            return $fields;
        }

        $values = array_map(static fn(Field $field): string|array => $field->value($record), array_intersect_key($fields, array_flip($deciding)));

        return array_filter($fields, fn(Field $field): bool => $this->isShown($field, $fields, $values));
    }

    /**
     * Determine if a field shows, given the values of the others
     *
     * @param Field $field
     * @param array<string, Field> $fields
     * @param array<string, string|list<string>> $values
     * @param list<string> $path
     * @return bool
     */
    private function isShown(Field $field, array $fields, array $values, array $path = []): bool
    {
        $condition = $field->getCondition();

        if ($condition === null) {
            return true;
        }

        $name = $condition['field'];

        if (!isset($fields[$name]) || in_array($name, $path, true)) {
            throw new \LogicException("The field \"{$field->getName()}\" depends on \"{$name}\", which is not in the same form.");
        }

        return array_intersect((array) $values[$name], $condition['values']) !== []
            && $this->isShown($fields[$name], $fields, $values, [...$path, $field->getName()]);
    }

    /**
     * Get a short mark of a value
     *
     * @param string|list<string> $value
     * @return string
     */
    private function hash(string|array $value): string
    {
        return substr(hash('sha256', json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)), 0, 16);
    }
}
