<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\TakesFiles;
use Doppar\Desk\Grid\Sequence;
use Doppar\Desk\Pages\Setting;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Entity\Model;

final class FormWriter
{
    use ChangesRecords;

    /**
     * @var array{0: Sequence|null}|null
     */
    private ?array $order = null;

    /**
     * @var array<string, list<array{field: string, values: list<string>}>>|null
     */
    private ?array $conditions = null;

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

            $isRefused = $exception instanceof \PDOException || $exception->getPrevious() instanceof \PDOException;
            $taken = $isRefused ? array_filter($written, fn(Field $field): bool => $this->isTaken($field, $given[$field->getName()], $record, $isNew, true)) : [];

            throw $taken === [] ? $exception : new InvalidForm(array_map(static fn(): string => Words::of('This is already in use.'), $taken));
        }

        foreach ($files as $field) {
            $field->keep($record);
        }

        return $record;
    }

    /**
     * Check what somebody filled in without saving it, and get the values of the fields that show
     *
     * @param Model $record
     * @param array<string, mixed> $input
     * @param list<string>|null $only
     * @return array<string, string|list<string>>
     * @throws InvalidForm
     */
    public function verify(Model $record, array $input, ?array $only = null): array
    {
        [$offered, $given] = $this->read($record, $input, [], $only);

        return array_intersect_key($given, array_filter($offered, fn(Field $field): bool => $this->isShown($field, $offered, $given)));
    }

    /**
     * Read the values and find out which of them changed
     *
     * @param Model $record
     * @param array<string, mixed> $input
     * @param array<string, mixed> $versions
     * @param list<string>|null $only
     * @return array{0: array<string, Field>, 1: array<string, string|list<string>>, 2: array<string, Field>, 3: array<string, string>}
     * @throws InvalidForm
     */
    private function read(Model $record, array $input, array $versions, ?array $only = null): array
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
        $shown = $only === null ? $shown : array_intersect_key($shown, array_flip($only));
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
        $boundary = app(Boundary::class);

        foreach ($fields as $name => $field) {
            $field->fill($record, $values[$name], $isNew);
        }

        if ($isNew && $boundary->columnOf($record, $this->resource) !== null) {
            $boundary->claim($record, $this->resource);
        }

        $this->form->beforeSave($record, $isNew);
        $boundary->claim($record, $this->resource);
        $sequence = $this->sequence();
        $sequence?->enter($record, isset($fields[$sequence->column()]));

        if (!$record->save()) {
            throw new \RuntimeException(Words::of('This could not be saved.'));
        }

        $orders = $this->orders($record, $fields);
        $before = array_map(static fn(Sequence $order): array => $order->keys($order->scopeOf($record)), $orders);

        foreach ($fields as $name => $field) {
            $field->store($record, $values[$name]);
        }

        foreach ($orders as $name => $order) {
            $scope = $order->scopeOf($record);
            $next = $order->next($scope);

            foreach (array_values(array_diff((array) $values[$name], $before[$name])) as $index => $key) {
                $order->put($key, $next + $index, $scope);
            }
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
            $errors[$name] ??= $field->problem($values[$name], $record) ?? ($this->isTaken($field, $values[$name], $record, $isNew) ? Words::of('This is already in use.') : null);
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
     * A row of another company counts only when the database refused the value, because it may allow the same one there.
     *
     * @param Field $field
     * @param string|list<string> $value
     * @param Model $record
     * @param bool $isNew
     * @param bool $everywhere
     * @return bool
     */
    private function isTaken(Field $field, string|array $value, Model $record, bool $isNew, bool $everywhere = false): bool
    {
        if ($record instanceof Setting || !$field->isUnique() || !is_string($value) || $value === '') {
            return false;
        }

        $others = $record->newQuery()->withoutSoftDeleteScope();
        $others = $everywhere ? $others : app(Boundary::class)->limitOwned($others, $this->resource);
        $others->where($field->getName(), $field->parse($value));

        if (!$isNew) {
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
        $deciding = $this->form->getDecidingFields();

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
        $this->conditions ??= $this->form->getConditions();

        foreach ($this->conditions[$field->getName()] ?? [] as $condition) {
            $name = $condition['field'];

            if (!isset($fields[$name]) || $name === $field->getName() || in_array($name, $path, true)) {
                throw new \LogicException("The field \"{$field->getName()}\" depends on \"{$name}\", which is not in the same form.");
            }

            if (array_intersect((array) $values[$name], $condition['values']) === [] || !$this->isShown($fields[$name], $fields, $values, [...$path, $field->getName()])) {
                return false;
            }
        }

        return true;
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

    /**
     * Get the order of the rows, looked up once for all rows that are saved
     *
     * @return Sequence|null
     */
    private function sequence(): ?Sequence
    {
        return ($this->order ??= [$this->resource?->ownSequence()])[0];
    }

    /**
     * Get the orders of the relations that are saved and that the table between keeps
     *
     * @param Model $record
     * @param array<string, Field> $fields
     * @return array<string, Sequence>
     */
    private function orders(Model $record, array $fields): array
    {
        $resource = $this->resource?->origin();
        $names = array_map(
            static fn(RelatedGrid $grid): string => $grid->getName(),
            array_filter($resource?->related() ?? [], static fn(RelatedGrid $grid): bool => $grid->getOrder() !== null && isset($fields[$grid->getName()]))
        );
        $related = $names === [] || $resource === null ? [] : array_intersect_key(app(DeskManager::class)->related($resource, $record), array_flip($names));

        return array_filter(
            array_map(static fn(RelatedResource $grid): ?Sequence => $grid->sequence($grid->getGrid()), $related),
            static fn(?Sequence $order): bool => $order?->isBetween() === true
        );
    }
}
