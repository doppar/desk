<?php

namespace Doppar\Desk\History;

use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

final class Undo
{
    public const FIELD = 'field';

    public const CHANGE = 'change';

    public const ROW = 'row';

    private readonly Tracker $tracker;

    /**
     * @param ChangeLog $log
     * @param Resource $resource
     */
    public function __construct(
        private readonly ChangeLog $log,
        private readonly Resource $resource,
    ) {
        $this->tracker = new Tracker($resource);
    }

    /**
     * Get the values to put back: that of one field, those of one change, or those the whole row had before the change
     *
     * @param Model $record
     * @param Change $change
     * @param string $scope
     * @param string $field
     * @return array<string, string|list<string>>
     */
    public function values(Model $record, Change $change, string $scope, string $field = ''): array
    {
        $values = $scope === self::ROW ? $this->log->valuesBefore($this->resource, $record, $change) : ChangeLog::earlier($change);
        $values = $scope === self::FIELD ? array_intersect_key($values, [$field => true]) : $values;
        $now = $this->tracker->read($record);

        return array_filter(
            $values,
            fn(string|array $value, string $name): bool => array_key_exists($name, $now) && $now[$name] !== $value && $this->tracker->label($name, true) !== null,
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Get the names of the fields that were changed again after a change
     *
     * @param Model $record
     * @param Change $change
     * @param array<string, string|list<string>> $values
     * @return list<string>
     */
    public function changedAgain(Model $record, Change $change, array $values): array
    {
        $now = $this->tracker->read($record);
        $changes = $change->changes();

        return $this->labels(array_filter(array_keys($values), static fn(string $name): bool => ($changes[$name]['to'] ?? null) !== $now[$name]));
    }

    /**
     * Put earlier values back, in the same way as if somebody filled them in
     *
     * @param Model $record
     * @param array<string, string|list<string>> $values
     * @return array{done: list<string>, left: list<string>}
     * @throws InvalidForm
     * @throws \RuntimeException
     */
    public function run(Model $record, array $values): array
    {
        $input = [];
        $columns = [];
        $fields = $this->tracker->form->getFields();

        foreach ($values as $name => $value) {
            if (!$this->tracker->canPutBack($name)) {
                continue;
            }

            $column = $this->tracker->column($name);

            if ($column !== null) {
                $columns[$name] = [$column, is_array($value) ? implode(',', $value) : $value];

                continue;
            }

            $revived = $fields[$name]->revive($value, $record);

            if ($revived !== null) {
                $input[$name] = $revived;
            }
        }

        if ($input === [] && $columns === []) {
            throw new \RuntimeException(Words::of('This cannot be put back any more.'));
        }

        $this->check($columns);
        (new FormWriter($this->tracker->form, resource: $this->resource, action: 'Undo'))->save($record, $input, prepare: static function (Model $record) use ($columns): void {
            foreach ($columns as $name => [$column, $value]) {
                $record->{$name} = $column->parse($value);
            }
        });

        $fresh = $record->newQuery()->where($record->getKeyName(), $record->getKey())->first();
        $now = $fresh instanceof Model ? $this->tracker->read($fresh) : [];
        $done = array_filter(array_keys($values), static fn(string $name): bool => ($now[$name] ?? null) === $values[$name]);

        return ['done' => $this->labels($done), 'left' => $this->labels(array_diff(array_keys($values), $done))];
    }

    /**
     * Get what is wrong with the values, with the name of each field
     *
     * @param InvalidForm $exception
     * @return string
     */
    public function explain(InvalidForm $exception): string
    {
        $lines = [];

        foreach ($exception->errors as $name => $problem) {
            $lines[] = ($this->tracker->label($name, true) ?? $name) . ": {$problem}";
        }

        return implode(' ', $lines);
    }

    /**
     * Refuse values that the grid would not accept either
     *
     * @param array<string, array{0: Column, 1: string}> $columns
     * @return void
     * @throws InvalidForm
     */
    private function check(array $columns): void
    {
        $errors = array_filter(array_map(static fn(array $item): ?string => $item[0]->problem($item[1]), $columns));

        if ($errors !== []) {
            throw new InvalidForm($errors);
        }
    }

    /**
     * Get the text people see for some fields
     *
     * @param array<int, string> $names
     * @return list<string>
     */
    private function labels(array $names): array
    {
        return array_values(array_map(fn(string $name): string => $this->tracker->label($name, true) ?? $name, $names));
    }
}
