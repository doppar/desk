<?php

namespace Doppar\Desk\Overview;

use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\ListField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

final class Presenter
{
    private readonly Resource $source;

    private readonly Form $form;

    /**
     * @var array<string, Column>
     */
    private readonly array $columns;

    /**
     * @var array<class-string<Model>, Resource|null>
     */
    private array $places = [];

    /**
     * @param Resource $resource
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        private readonly Resource $resource,
        private readonly DeskManager $desk,
        private readonly Access $access,
    ) {
        $this->source = $resource instanceof DeletedResource ? $resource->source() : $resource;
        $this->form = $this->source->getForm();
        $this->columns = $resource->getGrid()->getDetails();
    }

    /**
     * Get what the page of a row shows, without the relations that have a grid there
     *
     * @param Model $record
     * @param list<string> $relations
     * @return array{blocks: list<array<string, mixed>>, tabs: array<string, array{label: string, icon: string|null, blocks: list<array<string, mixed>>}>}
     */
    public function present(Model $record, array $relations = []): array
    {
        $fields = $this->fields($record);
        $overview = $this->overview($fields, $relations);

        return [
            'blocks' => $this->write($overview->getBlocks(), $record, $fields),
            'tabs' => array_filter(
                array_map(fn(Tab $tab): array => ['label' => $tab->getLabel(), 'icon' => $tab->icon, 'blocks' => $this->write($tab->blocks, $record, $fields)], $overview->getTabs()),
                static fn(array $tab): bool => $tab['blocks'] !== []
            ),
        ];
    }

    /**
     * Get the names of the columns and relations that the page of a row shows
     *
     * @param Model $record
     * @return list<string>
     */
    public function names(Model $record): array
    {
        $fields = $this->fields($record);
        $entries = array_map(fn(Entry|string $entry): ?Entry => is_string($entry) ? $this->entry($entry, $fields) : $entry, $this->overview($fields)->getEntries());

        return array_map(
            static fn(Entry $entry): string => $entry instanceof Column ? $entry->relation() ?? $entry->getName() : $entry->getName(),
            array_values(array_filter($entries, static fn(?Entry $entry): bool => $entry !== null && !($entry instanceof Column && $entry->counts() !== null)))
        );
    }

    /**
     * Get a field for a file that the page of a row shows
     *
     * @param Model $record
     * @param string $name
     * @return FileField|null
     */
    public function fileField(Model $record, string $name): ?FileField
    {
        $fields = $this->fields($record);

        foreach ($this->overview($fields)->getEntries() as $entry) {
            $entry = is_string($entry) ? $this->entry($entry, $fields) : $entry;

            if ($entry instanceof FileField && $entry->getName() === $name) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Get the address of a file of a row
     *
     * @param Model $record
     * @param string $name
     * @param string $value
     * @return string
     */
    public function fileUrl(Model $record, string $name, string $value): string
    {
        return $this->desk->recordUrl($this->resource, $record) . '/file?' . http_build_query(['name' => $name, 'v' => $value]);
    }

    /**
     * Get the name of a row as HTML, with a link to its page when the current user may open it
     *
     * @param Model $record
     * @param string $label
     * @return string
     */
    public function linkTo(Model $record, string $label): string
    {
        $entity = $record::class;

        if (!array_key_exists($entity, $this->places)) {
            $this->places[$entity] = array_find($this->desk->all(), static fn(Resource $resource): bool => $resource->entity() === $entity);
        }

        $place = $this->places[$entity];

        return $place !== null && $this->access->allows($place, 'view', $record)
            ? '<a class="dk-link" href="' . Text::escape($this->desk->recordUrl($place, $record)) . '">' . Text::escape($label) . '</a>'
            : Text::escape($label);
    }

    /**
     * Get the overview of the resource, or make one from its form and its grid
     *
     * @param array<string, Field> $fields
     * @param list<string> $relations
     * @return Overview
     */
    private function overview(array $fields, array $relations = []): Overview
    {
        $overview = $this->source->getOverview();

        if (!$overview->isEmpty()) {
            return $overview;
        }

        $fields = array_filter($fields, static fn(Field $field): bool => $field->isShown());
        $blocks = [];

        foreach ($this->form->getSections() as $section) {
            $names = array_map(static fn(Field $field): string => $field->getName(), $section->getFields());
            $names = array_values(array_filter($names, static fn(string $name): bool => isset($fields[$name])));

            if ($names !== []) {
                $blocks[] = $section->toBlock()->entries($names);
            }
        }

        $known = $this->form->getFieldsFor(false);
        $others = array_values(array_filter($this->columns, static fn(Column $column): bool => $column->counts() === null
            ? !isset($known[$column->relation() ?? $column->getName()]) && !in_array($column->relation() ?? '', $relations, true)
            : !in_array($column->counts(), $relations, true)));

        if ($others !== []) {
            $blocks[] = Block::make('Details')->aside($blocks !== [])->columns(1)->entries($others);
        }

        return $overview->blocks($blocks);
    }

    /**
     * Get the fields of the form that apply to a row
     *
     * @param Model $record
     * @return array<string, Field>
     */
    private function fields(Model $record): array
    {
        return (new FormWriter($this->form))->shownFor($record);
    }

    /**
     * Get the values of blocks as HTML
     *
     * @param list<Block> $blocks
     * @param Model $record
     * @param array<string, Field> $fields
     * @return list<array{title: string, description: string, aside: bool, columns: int, entries: list<array{name: string, label: string, html: string, isWide: bool}>}>
     */
    private function write(array $blocks, Model $record, array $fields): array
    {
        $written = [];

        foreach ($blocks as $block) {
            $entries = [];

            foreach ($block->getEntries() as $entry) {
                $shown = is_string($entry) ? $this->entry($entry, $fields) : $entry;

                if ($shown === null) {
                    continue;
                }

                $html = $shown->show($record, $this);
                $entries[] = [
                    'name' => $shown->getName(),
                    'label' => is_string($entry) && isset($fields[$entry]) ? $fields[$entry]->getLabel() : $shown->getLabel(),
                    'html' => $html === '' ? '<span class="dk-empty">—</span>' : $html,
                    'isWide' => $shown->isWide() && $html !== '',
                ];
            }

            if ($entries !== []) {
                $written[] = [
                    'title' => $block->getTitle(),
                    'description' => $block->getDescription(),
                    'aside' => $block->isAside(),
                    'columns' => $block->getColumns(),
                    'entries' => $entries,
                ];
            }
        }

        return $written;
    }

    /**
     * Get what shows a value by its name, or nothing when the field does not apply to the row
     *
     * @param string $name
     * @param array<string, Field> $fields
     * @return Entry|null
     */
    private function entry(string $name, array $fields): ?Entry
    {
        $field = $this->form->getFields()[$name] ?? null;

        if ($field !== null && !isset($fields[$name]) && $field->isOffered(false)) {
            return null;
        }

        $column = $this->columns[$name]
            ?? array_find($this->columns, static fn(Column $column): bool => $column->relation() === $name && $column->counts() === null);

        if ($field !== null && ($column === null || $field->isWide() || $field instanceof RelationField || $field instanceof ListField)) {
            return $field;
        }

        return $column ?? throw new \LogicException("The overview of {$this->source->origin()->slug()} names \"{$name}\", which is not in its form or its grid.");
    }
}
