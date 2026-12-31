<?php

namespace Doppar\Desk\History;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Contracts\Encryptable;

final class Tracker
{
    public readonly Form $form;

    /**
     * @var array<string, Field|Column|string>
     */
    private array $places = [];

    /**
     * @var array<string, true>
     */
    private array $shown = [];

    /**
     * @var array<string, true>
     */
    private array $secret = [];

    /**
     * @param Resource $resource
     */
    public function __construct(Resource $resource)
    {
        $this->form = $resource->getForm();
        $entity = $resource->newEntity();
        $settings = $resource->getHistory();
        $grid = $resource->getGrid();
        $columns = $grid->getDetails();
        $order = $grid->getOrder()['column'] ?? null;
        $skipped = [...$settings->getExcept(), $entity->getKeyName(), $entity->getSoftDeleteColumn(), 'created_at', 'updated_at'];

        foreach ($this->form->getFields() as $name => $field) {
            if ($field->isSaved()) {
                $this->places[$name] = $field;
            }
        }

        foreach ($columns as $name => $column) {
            $this->shown[$column->relation() ?? $name] = true;

            if ($column->relation() === null && $column->counts() === null && $entity->hasTableColumn($name)) {
                $this->places[$name] ??= $column;
            }
        }

        foreach ($settings->getAlso() as $name => $label) {
            $this->places[$name] ??= $label;
            $this->shown[$name] = true;
        }

        if ($order !== null) {
            $this->places[$order] ??= 'Position';
            $this->shown[$order] = true;
        }

        $this->places = array_diff_key($this->places, array_flip(array_filter($skipped)));
        $this->findSecrets($entity);
    }

    /**
     * Get the values of a row by the name of the field, without the secret ones
     *
     * @param Model $record
     * @return array<string, string|list<string>>
     */
    public function read(Model $record): array
    {
        $values = [];

        foreach (array_diff_key($this->places, $this->secret) as $name => $place) {
            $values[$name] = $place instanceof Field ? $place->value($record) : Text::plain($record->{$name});
        }

        return $values;
    }

    /**
     * Get the secret values of a row as they are stored, only to find out if they change
     *
     * @param Model $record
     * @return array<string, string>
     */
    public function secrets(Model $record): array
    {
        $values = [];

        foreach (array_keys($this->secret) as $name) {
            $values[$name] = Text::plain($record->getAttributes()[$name] ?? null);

            if ($values[$name] !== '' && $record instanceof Encryptable && in_array($name, $record->getEncryptedProperties(), true)) {
                $values[$name] = Text::plain(decrypt($values[$name]));
            }
        }

        return $values;
    }

    /**
     * Get the text people see for a field, when they may see it
     *
     * Somebody who may not change the row sees only what the grid shows.
     *
     * @param string $name
     * @param bool $mayUpdate
     * @return string|null
     */
    public function label(string $name, bool $mayUpdate): ?string
    {
        $place = $this->places[$name] ?? null;

        if ($place === null || (!$mayUpdate && !isset($this->shown[$name]))) {
            return null;
        }

        return is_string($place) ? Words::of($place) : $place->getLabel();
    }

    /**
     * Get the text of a value
     *
     * @param string $name
     * @param string|list<string> $value
     * @return string
     */
    public function text(string $name, string|array $value): string
    {
        $place = $this->places[$name] ?? '';

        return match (true) {
            $place instanceof Field => $place->describe($value),
            $place instanceof BadgeColumn => $place->labelOf($this->line($value)),
            default => $this->line($value),
        };
    }

    /**
     * Get the HTML of a value that has a color, when it is one of the options
     *
     * @param string $name
     * @param string|list<string> $value
     * @return string|null
     */
    public function badge(string $name, string|array $value): ?string
    {
        $place = $this->places[$name] ?? null;

        if (!is_string($value) || !($place instanceof SelectField || $place instanceof BadgeColumn) || !isset($place->getOptions()[$value])) {
            return null;
        }

        return '<span class="dk-badge dk-badge--' . Text::escape($place->colorOf($value)) . '">'
            . Icon::svg($place->iconOf($value)) . Text::escape($place->labelOf($value)) . '</span>';
    }

    /**
     * Get the text of each part of a value that holds many, or nothing when it holds one
     *
     * @param string $name
     * @param list<string> $values
     * @return list<string>|null
     */
    public function items(string $name, array $values): ?array
    {
        $place = $this->places[$name] ?? null;

        return $place instanceof Field && $place->isList() && !($place instanceof RelationField && !$place->isMany()) ? $place->items($values) : null;
    }

    /**
     * Determine if people can put an earlier value of a field back, which is so when they can change it by hand
     *
     * @param string $name
     * @return bool
     */
    public function canPutBack(string $name): bool
    {
        $place = $this->places[$name] ?? null;

        return !isset($this->secret[$name]) && match (true) {
            $place instanceof Field => $place->isOffered(false) && !$place->isLocked(),
            $place instanceof Column => $place->isEditable(),
            default => false,
        };
    }

    /**
     * Get the column of the grid that a value is put back with, when the form does not have it
     *
     * @param string $name
     * @return Column|null
     */
    public function column(string $name): ?Column
    {
        $place = $this->places[$name] ?? null;

        return $place instanceof Column ? $place : null;
    }

    /**
     * Find the fields whose values are never kept
     *
     * @param Model $entity
     * @return void
     */
    private function findSecrets(Model $entity): void
    {
        $hidden = \Closure::bind(static fn(Model $model): array => $model->unexposable, null, Model::class)($entity);
        $hidden = [...$hidden, ...($entity instanceof Encryptable ? $entity->getEncryptedProperties() : [])];

        foreach ($this->places as $name => $place) {
            if ($place instanceof PasswordField || in_array($name, $hidden, true)) {
                $this->secret[$name] = true;
            }
        }
    }

    /**
     * Get a value as one line of text
     *
     * @param string|list<string> $value
     * @return string
     */
    private function line(string|array $value): string
    {
        return is_array($value) ? implode(', ', $value) : $value;
    }

    /**
     * Read the names of all related rows in some changes at once
     *
     * @param list<array<string, array<string, mixed>>> $changes
     * @return void
     */
    public function prepare(array $changes): void
    {
        foreach ($this->places as $name => $place) {
            if (!$place instanceof RelationField) {
                continue;
            }

            $keys = [];

            foreach ($changes as $change) {
                foreach (['from', 'to'] as $side) {
                    $keys = [...$keys, ...(is_array($change[$name][$side] ?? null) ? $change[$name][$side] : [])];
                }
            }

            $place->items($place->trust(array_values(array_unique($keys))));
        }
    }
}
