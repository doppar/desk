<?php

namespace Doppar\Desk\Form\Fields;

use Closure;
use Doppar\Desk\Overview\Presenter;
use Doppar\Desk\Query\Related;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

class RelationField extends Field
{
    private const LIMIT = 30;

    private const SHOWN = 100;

    protected string $title = 'name';

    protected ?string $subtitle = null;

    protected ?Closure $scope = null;

    protected ?Model $owner = null;

    /**
     * @var array<string, string|null>
     */
    private array $found = [];

    /**
     * @var array<int|string, string>
     */
    private array $names = [];

    /**
     * @var array<string, true>
     */
    private array $trusted = [];

    /**
     * @var array{related: Model, key: string, column: string|null}|null
     */
    protected ?array $link = null;

    /**
     * Set the column that names the related rows
     *
     * @param string $column
     * @return static
     */
    public function title(string $column): static
    {
        $this->title = $column;

        return $this;
    }

    /**
     * Set a second column to tell related rows apart, such as an email address
     *
     * @param string $column
     * @return static
     */
    public function subtitle(string $column): static
    {
        $this->subtitle = $column;

        return $this;
    }

    /**
     * Offer only some of the related rows
     *
     * @param Closure(Builder): mixed $scope
     * @return static
     */
    public function scope(Closure $scope): static
    {
        $this->scope = $scope;

        return $this;
    }

    /**
     * Set the entity that has the relation
     *
     * @param Model $owner
     * @return static
     */
    public function of(Model $owner): static
    {
        $this->owner = $owner;

        return $this;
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
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'relation';
    }

    /**
     * Determine if the value is a list
     *
     * @return bool
     */
    public function isList(): bool
    {
        return true;
    }

    /**
     * Determine if a row can have many related rows
     *
     * @return bool
     */
    public function isMany(): bool
    {
        return $this->link()['column'] === null;
    }

    /**
     * Get the keys of the related rows
     *
     * @param Model $record
     * @return list<string>
     */
    public function value(Model $record): array
    {
        ['key' => $key, 'column' => $column] = $this->link();

        if ($column !== null) {
            return $this->trust($this->read([Text::plain($record->{$column})]));
        }

        $keys = [];

        foreach (app(Boundary::class)->limitRelated($record->{$this->name}(), $record)->get() as $related) {
            $keys[] = Text::plain($related->{$key});
        }

        return $this->trust($this->read($keys));
    }

    /**
     * Name the related rows with these keys, because they come from a row and not from the browser
     *
     * @param list<string> $keys
     * @return list<string>
     */
    public function trust(array $keys): array
    {
        $this->trusted += array_fill_keys($keys, true);

        return $keys;
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return list<string>
     */
    public function read(mixed $input): array
    {
        $keys = array_map(Text::plain(...), array_filter(is_array($input) ? $input : [$input], is_scalar(...)));
        $keys = array_values(array_unique(array_filter($keys, static fn(string $key): bool => $key !== '')));
        sort($keys, SORT_STRING);

        return $keys;
    }

    /**
     * Get the related rows with their names
     *
     * @param string|list<string> $value
     * @return list<array{value: string, label: string, note: string}>
     */
    public function state(string|array $value): array
    {
        $keys = $this->read($value);

        if ($keys === []) {
            return [];
        }

        $known = array_values(array_filter($keys, fn(string $key): bool => isset($this->trusted[$key])));
        $given = array_values(array_diff($keys, $known));
        $boundary = app(Boundary::class);
        $query = fn(): Builder => $this->link()['related']->newQuery();
        $found = array_column([
            ...($known === [] ? [] : $this->options($boundary->limitRelated($query(), $this->owner ?? $this->link()['related'])->whereIn($this->link()['key'], $known))),
            ...($given === [] ? [] : $this->options($boundary->limit($query())->whereIn($this->link()['key'], $given))),
        ], null, 'value');

        return array_map(static fn(string $key): array => $found[$key] ?? ['value' => $key, 'label' => $key, 'note' => Words::of('missing')], $keys);
    }

    /**
     * Get the related rows to pick from
     *
     * @param string $search
     * @return list<array{value: string, label: string, note: string}>
     */
    public function choices(string $search = ''): array
    {
        $query = $this->offered();

        if ($search !== '') {
            $like = '%' . Like::escape($query, $search) . '%';
            $columns = array_filter([$this->title, $this->subtitle]);
            $operator = $query->getDriver() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->whereNested(static function (Builder $nested) use ($columns, $operator, $like): void {
                foreach ($columns as $column) {
                    $nested->orWhere($column, $operator, $like);
                }
            });
        }

        return $this->options($query->orderBy($this->title)->limit(self::LIMIT));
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
        $keys = $this->read($value);

        if (!$this->isMany() && count($keys) > 1) {
            return Words::of('Pick one row.');
        }

        $added = array_values(array_diff($keys, $record->getKey() === null ? [] : $this->value($record)));

        if ($added === []) {
            return null;
        }

        $known = 0;

        foreach (array_chunk($added, 500) as $some) {
            $known += $this->offered()->whereIn($this->link()['key'], $some)->count();
        }

        return $known === count($added) ? null : Words::of('Pick from the list. A row that you picked is gone.');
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
        $column = $this->link()['column'];
        $key = $this->read($value)[0] ?? null;

        if ($column !== null && ($key !== null || !$isNew)) {
            $this->put($record, $column, $key);
        }
    }

    /**
     * Link the related rows after the row is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @return void
     */
    public function store(Model $record, string|array $value): void
    {
        if ($this->isMany()) {
            $record->{$this->name}()->relate([...$this->read($value), ...$this->hidden($record)]);
        }
    }

    /**
     * Get the keys of related rows that belong to other companies, which nobody here may take away
     *
     * @param Model $record
     * @return list<string>
     */
    private function hidden(Model $record): array
    {
        if (app(Boundary::class)->forRelated($record) === null) {
            return [];
        }

        $keys = array_map(fn(Model $row): string => Text::plain($row->{$this->link()['key']}), array_values($record->{$this->name}()->get()->all()));

        return array_values(array_diff($keys, $this->value($record)));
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
        $chosen = $this->state($value);
        $isMany = $this->isMany();
        $names = Words::list(array_column($chosen, 'label'));
        $empty = $this->placeholder !== '' ? $this->getPlaceholder() : Words::of('Pick :name', ['name' => Words::inside($this->getLabel())]);

        return '<div class="dk-relation" data-control data-chosen="' . $this->json($chosen) . '"' . ($isMany ? ' data-many' : '') . ' data-placeholder="' . Text::escape($empty) . '">'
            . "<button type=\"button\" class=\"dk-select\" aria-haspopup=\"dialog\"{$attributes}><span" . ($names === '' ? ' class="is-blank"' : '') . '>'
            . Text::escape($names === '' ? $empty : $names) . '</span>' . Icon::svg('down') . '</button></div>';
    }

    /**
     * Get the related rows that may be picked
     *
     * @return Builder
     */
    private function offered(): Builder
    {
        $query = $this->candidates();

        if ($this->scope !== null) {
            $query->whereNested($this->scope);
        }

        return $query;
    }

    /**
     * Get the rows to pick from, before the scope of the field
     *
     * @return Builder
     */
    protected function candidates(): Builder
    {
        return app(Boundary::class)->limit($this->link()['related']->newQuery());
    }

    /**
     * Read related rows as options
     *
     * @param Builder $query
     * @return list<array{value: string, label: string, note: string}>
     */
    private function options(Builder $query): array
    {
        $options = [];

        foreach ($query->get() as $row) {
            $value = Text::plain($row->{$this->link()['key']});
            $label = Text::plain($row->{$this->title});
            $options[] = [
                'value' => $value,
                'label' => $label === '' ? $value : $label,
                'note' => $this->subtitle === null ? '' : Text::plain($row->{$this->subtitle}),
            ];
        }

        return $options;
    }

    /**
     * Get how the rows are related, with the column of the row when it can have one only
     *
     * @return array{related: Model, key: string, column: string|null}
     */
    protected function link(): array
    {
        if ($this->link !== null) {
            return $this->link;
        }

        $owner = $this->owner ?? throw new \LogicException("The field \"{$this->name}\" does not know its entity yet.");

        if (!method_exists($owner, $this->name)) {
            throw new \LogicException($owner::class . " has no relation \"{$this->name}\".");
        }

        $owner->{$this->name}();
        $type = $owner->getLastRelationType();
        $related = Related::entity($owner);

        return $this->link = match ($type) {
            'bindTo' => ['related' => $related, 'key' => $owner->getLastForeignKey(), 'column' => $owner->getLastLocalKey()],
            'bindToMany' => ['related' => $related, 'key' => $related->getKeyName(), 'column' => null],
            default => throw new \LogicException("The field \"{$this->name}\" needs a relation defined with bindTo or bindToMany."),
        };
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return list<string>
     * @throws \InvalidArgumentException
     */
    public function import(string $text): array
    {
        $key = $this->keyOf($text);

        if ($key !== null || !$this->isMany()) {
            return [$key ?? throw new \InvalidArgumentException("There is no \"{$text}\" to pick.")];
        }

        return array_map(
            fn(string $name): string => $this->keyOf($name) ?? throw new \InvalidArgumentException("There is no \"{$name}\" to pick."),
            array_values(array_filter(array_map(trim(...), preg_split('/[,;]/', $text) ?: []), static fn(string $name): bool => $name !== ''))
        );
    }

    /**
     * Find the key of a row by its title or by the key itself
     *
     * @param string $text
     * @return string|null
     * @throws \InvalidArgumentException
     */
    private function keyOf(string $text): ?string
    {
        if (array_key_exists($text, $this->found)) {
            return $this->found[$text];
        }

        $key = $this->link()['key'];
        $rows = $this->offered()->where($this->title, $text)->limit(2)->get()->all();

        if (count($rows) > 1) {
            throw new \InvalidArgumentException(Words::of('More than one is called ":text". Write its :key instead.', ['text' => $text, 'key' => $key]));
        }

        if ($rows === [] && preg_match('/^(\d{1,18}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}|[0-9a-z]{26})$/i', $text) === 1) {
            try {
                $rows = $this->offered()->where($key, $text)->limit(1)->get()->all();
            } catch (\RuntimeException) {
                $rows = [];
            }
        }

        $row = array_values($rows)[0] ?? null;

        return $this->found[$text] = $row === null ? null : Text::plain($row->{$key});
    }

    /**
     * Get the names of the related rows
     *
     * @param list<string> $values
     * @return list<string>
     */
    public function items(array $values): array
    {
        $unknown = array_values(array_diff($values, array_map(strval(...), array_keys($this->names))));

        foreach (array_chunk($unknown, 500) as $some) {
            foreach ($this->state($some) as $item) {
                $this->names[$item['value']] = $item['note'] === 'missing' && $item['label'] === $item['value'] ? "{$item['value']} (deleted)" : $item['label'];
            }
        }

        return array_map(fn(string $value): string => $this->names[$value], $values);
    }

    /**
     * Get the HTML that shows a value before it is saved, or nothing when there is no value
     *
     * @param string|list<string> $value
     * @return string
     */
    public function preview(string|array $value): string
    {
        $names = array_map(Text::escape(...), $this->items($this->read($value)));

        return $this->isMany() && $names !== []
            ? '<span class="dk-tags">' . implode('', array_map(static fn(string $name): string => "<span class=\"dk-tag\">{$name}</span>", $names)) . '</span>'
            : implode('', $names);
    }

    /**
     * Get what to fill in so that a row has an earlier value again, without the related rows that are gone
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return list<string>|null
     */
    public function revive(string|array $value, Model $record): ?array
    {
        $keys = $this->read($value);
        $known = $this->value($record);

        foreach (array_chunk(array_values(array_diff($keys, $known)), 500) as $some) {
            foreach ($this->options($this->offered()->whereIn($this->link()['key'], $some)) as $option) {
                $known[] = $option['value'];
            }
        }

        $kept = array_values(array_intersect($keys, $known));

        return $kept === [] && $keys !== [] ? null : $kept;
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
        $keys = $this->value($record);

        if ($keys === []) {
            return '';
        }

        ['related' => $related, 'key' => $key] = $this->link();
        $rows = app(Boundary::class)->limitRelated($related->newQuery(), $record)->whereIn($key, array_slice($keys, 0, self::SHOWN))->orderBy($this->title)->get()->all();
        $names = array_map(function (Model $row) use ($key, $presenter): string {
            $label = Text::plain($row->{$this->title});

            return $presenter->linkTo($row, $label === '' ? Text::plain($row->{$key}) : $label);
        }, array_values($rows));

        if (!$this->isMany()) {
            $note = $this->subtitle === null || $rows === [] ? '' : Text::plain(array_values($rows)[0]->{$this->subtitle});

            return ($names[0] ?? Text::escape($keys[0]) . ' <small>' . Text::escape(Words::of('missing')) . '</small>')
                . ($note === '' ? '' : '<small class="dk-cell__more">' . Text::escape($note) . '</small>');
        }

        $more = count($keys) - self::SHOWN;

        return '<span class="dk-tags">' . implode('', array_map(static fn(string $name): string => "<span class=\"dk-tag\">{$name}</span>", $names))
            . ($more > 0 ? '<span class="dk-tag dk-tag--more">+' . Words::number($more) . '</span>' : '') . '</span>';
    }
}
