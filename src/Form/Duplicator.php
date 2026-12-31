<?php

namespace Doppar\Desk\Form;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Phaseolies\Database\Entity\Model;

final class Duplicator
{
    /**
     * @var list<FileField>
     */
    private array $files = [];

    /**
     * @param Resource $resource
     * @param Model $original
     * @param Form $form
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        private readonly Resource $resource,
        private readonly Model $original,
        private readonly Form $form,
        private readonly DeskManager $desk,
        private readonly Access $access,
    ) {
        foreach ($this->fields() as $field) {
            if ($field instanceof FileField) {
                $field->copyFrom($original);
            }
        }
    }

    /**
     * Get the values that the form of the copy starts with
     *
     * @return array<string, string|list<string>>
     */
    public function values(): array
    {
        $copied = $this->fields();

        return array_map(
            fn(Field $field): string|array => isset($copied[$field->getName()]) ? $field->copy($this->original) : $field->initial(),
            $this->form->getFieldsFor(true)
        );
    }

    /**
     * Copy what belongs to the row after its copy is saved
     *
     * @param Model $copy
     * @return void
     */
    public function finish(Model $copy): void
    {
        $this->form->afterCopy($copy, $this->original);
        $offered = $this->form->getFieldsFor(true);
        $sources = array_filter(
            $this->desk->related($this->resource, $this->original),
            static fn(RelatedResource $related): bool => $related->isCopied() && !isset($offered[$related->name()])
        );

        if ($sources === []) {
            return;
        }

        foreach ($this->desk->related($this->resource, $copy) as $name => $target) {
            if (isset($sources[$name])) {
                $fields = $target->origin()->getForm()->getFields();
                $sources[$name]->copyTo(
                    $target,
                    fn(Model $row): Model => $this->copyRow($row, $fields),
                    fn(Model $new, Model $row) => $this->copyRelations($new, $row, $fields)
                );
            }
        }
    }

    /**
     * Remove the files that were copied for rows that could not be saved
     *
     * @return void
     */
    public function undo(): void
    {
        foreach ($this->files as $field) {
            $field->undo();
        }

        $this->files = [];
    }

    /**
     * Get the fields that take their value from the row, as far as the current user may see it
     *
     * @return array<string, Field>
     */
    private function fields(): array
    {
        $order = $this->resource->getGrid()->getOrder()['column'] ?? null;
        $fields = array_filter(
            $this->form->getFieldsFor(true),
            static fn(Field $field): bool => $field->isCopied() && $field->isSaved() && !$field->isLocked() && $field->getName() !== $order
        );

        if ($this->access->allows($this->resource, 'update', $this->original)) {
            return $fields;
        }

        $seen = (new Presenter($this->resource, $this->desk, $this->access))->names($this->original);

        return array_intersect_key($fields, array_flip($seen));
    }

    /**
     * Copy a related row without saving it
     *
     * @param Model $row
     * @param array<string, Field> $fields
     * @return Model
     */
    private function copyRow(Model $row, array $fields): Model
    {
        $copy = $row->fork($row->usesTimestamps() ? ['created_at', 'updated_at'] : []);
        $copy->setConnectionName($row->getConnectionName());

        foreach (array_intersect_key($fields, $copy->getAttributes()) as $name => $field) {
            if ($field instanceof FileField) {
                $field = $this->files[] = clone $field;
                $field->copyFrom($row);
            } elseif ($field->isCopied() && !$field->isUnique()) {
                continue;
            }

            $copy->{$name} = null;
            $field->fill($copy, $field->isCopied() ? $field->copy($row) : $field->initial(), true);
        }

        return $copy;
    }

    /**
     * Give the copy of a related row the same relations, such as its tags
     *
     * @param Model $copy
     * @param Model $row
     * @param array<string, Field> $fields
     * @return void
     */
    private function copyRelations(Model $copy, Model $row, array $fields): void
    {
        foreach ($fields as $field) {
            if ($field instanceof RelationField && $field->isMany() && $field->isCopied() && $field->isSaved()) {
                $field->store($copy, $field->value($row));
            }
        }
    }
}
