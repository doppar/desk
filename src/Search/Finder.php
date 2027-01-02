<?php

namespace Doppar\Desk\Search;

use Doppar\Desk\Account\Feature;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Page;
use Doppar\Desk\Query\Compiler;
use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\Phrase;
use Doppar\Desk\Query\ParsedFilter;
use Doppar\Desk\Query\Ranked;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Switcher;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Auth\Authable;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Log;

class Finder
{
    public const ROWS = 5;

    public const RECENT = 6;

    private const MAX_LENGTH = 200;

    private const MAX_WORDS = 8;

    private const EXCERPT = 90;

    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param MediaLibrary $library
     * @param float $seconds
     */
    public function __construct(
        protected readonly DeskManager $desk,
        protected readonly Access $access,
        protected readonly MediaLibrary $library,
        protected readonly float $seconds = 1.5,
    ) {}

    /**
     * Get the pages that the current user can go to, and what they can create
     *
     * @return list<array<string, string>>
     */
    public function places(): array
    {
        $pages = [$this->place(Words::of('Go to'), Words::of('Dashboard'), 'grid', $this->desk->url())];
        $forms = [];

        foreach ($this->desk->visible() as $resource) {
            if (!$resource->isInMenu()) {
                continue;
            }

            $pages[] = $this->place(Words::of('Go to'), $resource->label(), $resource->icon(), $this->desk->resourceUrl($resource), $this->alsoFound((string) $resource->group(), $resource->label(...)));

            if ($this->access->allows($resource, 'create') && !$resource->getForm()->isEmpty()) {
                $forms[] = $this->place(Words::of('Create'), Words::of('New :name', ['name' => Words::inside($resource->singular())]), 'plus', $this->desk->recordUrl($resource), trim('create add ' . $this->alsoFound('', $resource->singular(...))));
            }
        }

        foreach (array_filter($this->desk->visiblePages(), static fn(Page $page): bool => $page->isInMenu()) as $page) {
            $pages[] = $this->place(Words::of('Go to'), $page->label(), $page->icon(), $this->desk->url($page->slug()), trim("{$page->description()} {$this->alsoFound((string) $page->group(), $page->label(...))}"));
        }

        if ($this->access->user() instanceof Authable && Feature::Profile->isOn()) {
            $pages[] = $this->place(Words::of('Go to'), Words::of('Settings'), 'settings', $this->desk->url('account'), 'settings account profile password');
        }

        foreach (app(Teams::class)->isOn() ? app(Switcher::class)->find()['teams'] : [] as $team) {
            if (!$team['isOpen']) {
                $pages[] = $this->place(Words::of('Switch to'), $team['name'], 'building', $team['url']);
            }
        }

        return [...$pages, ...$forms];
    }

    /**
     * Get the rows that were opened before, in the same order, as far as the current user may still see them
     *
     * @param list<string> $places
     * @return list<array<string, string|null>>
     */
    public function recent(array $places): array
    {
        $visible = $this->desk->visible();
        $keys = [];
        $found = [];

        foreach (array_slice($places, 0, self::RECENT) as $place) {
            [$slug, $key] = [...explode('/', $place, 2), ''];

            if (isset($visible[$slug]) && !$visible[$slug] instanceof MediaResource && $key !== '') {
                $keys[$slug][] = $key;
            }
        }

        foreach ($keys as $slug => $wanted) {
            $resource = $visible[$slug];
            $grid = $resource->getGrid();
            $query = new GridQuery($resource, $grid);
            $rows = $this->attempt($resource, static fn(): array => $query->records(array_map($query->castKey(...), $wanted), [])) ?? [];

            foreach ($this->allowed($resource, $rows) as $record) {
                $found["{$slug}/{$record->getKey()}"] = [...$this->item($resource, $grid, $record), 'detail' => $resource->singular()];
            }
        }

        return array_values(array_filter(array_map(static fn(string $place): ?array => $found[$place] ?? null, $places)));
    }

    /**
     * Find rows in every resource, and stop early when that takes too long
     *
     * The answer names the resources that are left, so that the browser can show what was found and ask for the rest.
     *
     * @param string $text
     * @param list<string>|null $only
     * @return array{groups: list<array<string, mixed>>, rest: list<string>, failed: list<string>}
     */
    public function find(string $text, ?array $only = null): array
    {
        $words = $this->words($text);
        $resources = $words === [] ? [] : $this->desk->visible();
        $resources = $only === null ? $resources : array_intersect_key($resources, array_flip($only));
        $end = hrtime(true) + (int) ($this->seconds * 1e9);
        $groups = [];
        $failed = [];

        while ($resources !== []) {
            $resource = array_shift($resources);
            $group = $this->attempt($resource, fn(): array => $resource instanceof MediaResource
                ? $this->files($resource, $words)
                : $this->rows($resource, $words));

            if ($group === null) {
                $failed[] = $resource->label();
            } elseif ($group !== []) {
                $groups[] = $group;
            }

            if (hrtime(true) > $end) {
                break;
            }
        }

        return [
            'groups' => $groups,
            'rest' => array_values(array_map(static fn(Resource $resource): string => $resource->slug(), $resources)),
            'failed' => $failed,
        ];
    }

    /**
     * Find rows of one resource
     *
     * @param Resource $resource
     * @param list<string> $words
     * @return array<string, mixed>
     */
    private function rows(Resource $resource, array $words): array
    {
        $grid = $resource->getGrid();
        $columns = $this->columns($resource, $grid);

        $engine = $this->engine($resource, $grid, implode(' ', $words));

        if ($columns === [] && $engine === null) {
            return [];
        }

        $query = (new Compiler([], $columns, $engine))->apply(
            $resource->records(),
            new ParsedFilter(new AllOf(array_map(static fn(string $word): Phrase => new Phrase($word), $words)))
        );
        $title = $resource->titleColumn();

        if ($engine !== null) {
            Ranked::sort($query, $resource->newEntity()->getKeyName(), $engine->best(implode(' ', $words), $resource->records()));
        } elseif ($grid->isCounted() && $title !== null && in_array($title, $columns, true)) {
            $this->rank($query, $title, implode(' ', $words));
        }

        $engine !== null ?: $query->orderBy($resource->newEntity()->getKeyName(), 'DESC');
        $rows = array_values($query->limit(self::ROWS + 1)->get()->all());
        $hasMore = count($rows) > self::ROWS;
        $rows = $this->allowed($resource, array_slice($rows, 0, self::ROWS));
        $exact = $this->byKey($resource, $grid, $words);

        if ($exact !== null) {
            $rows = [$exact, ...array_filter($rows, static fn(Model $record): bool => (string) $record->getKey() !== (string) $exact->getKey())];
        }

        return $this->group(
            $resource,
            array_map(fn(Model $record): array => $this->item($resource, $grid, $record, $columns, $words), $rows),
            $hasMore && $grid->isSearchable() ? $this->desk->resourceUrl($resource) . '?' . http_build_query(['filter' => $this->filter($words)]) : null
        );
    }

    /**
     * Find files of the media library
     *
     * @param MediaResource $resource
     * @param list<string> $words
     * @return array<string, mixed>
     */
    private function files(MediaResource $resource, array $words): array
    {
        if (!$this->library->isReady()) {
            return [];
        }

        $text = implode(' ', $words);
        $url = $this->desk->resourceUrl($resource);
        $page = $this->library->page(['search' => $text]);
        $files = array_filter($page['files'], fn(Media $media): bool => $this->library->allows('view', $media));

        return $this->group($resource, array_map(fn(Media $media): array => [
            'place' => null,
            'title' => (string) $media->name,
            'detail' => (string) $media->folder,
            'url' => "{$url}?file={$media->id}",
            'icon' => $media->isImage() ? 'image' : 'file',
            'picture' => $media->isImage() ? '<img class="dk-picture" src="' . Text::escape($this->library->address($media, true)) . '" alt="" loading="lazy">' : null,
        ], array_slice($files, 0, self::ROWS)), count($files) > self::ROWS ? "{$url}?" . http_build_query(['search' => $text]) : null);
    }

    /**
     * Describe the rows of one resource, or nothing when there are none
     *
     * @param Resource $resource
     * @param array<int, array<string, string|null>> $items
     * @param string|null $more
     * @return array<string, mixed>
     */
    private function group(Resource $resource, array $items, ?string $more): array
    {
        return $items === [] ? [] : [
            'name' => $resource->slug(),
            'label' => $resource->label(),
            'items' => array_values($items),
            'more' => $more,
        ];
    }

    /**
     * Describe one row
     *
     * @param Resource $resource
     * @param Grid $grid
     * @param Model $record
     * @param list<string> $columns
     * @param list<string> $words
     * @return array<string, string|null>
     */
    private function item(Resource $resource, Grid $grid, Model $record, array $columns = [], array $words = []): array
    {
        $title = $resource->titleOf($record);
        $picture = null;

        foreach ($grid->getColumns() as $column) {
            $picture ??= $column->relation() === null ? $column->picture($record) : null;
        }

        return [
            'place' => "{$resource->slug()}/{$record->getKey()}",
            'title' => $this->excerpt($title, []),
            'detail' => $this->match($resource, $grid, $record, $title, $columns, $words) ?? $resource->detailOf($record),
            'url' => $this->desk->recordUrl($resource, $record),
            'icon' => $resource->icon(),
            'picture' => $picture,
        ];
    }

    /**
     * Get the text around a word that is not in the title of a row, so that people see why the row was found
     *
     * @param Resource $resource
     * @param Grid $grid
     * @param Model $record
     * @param string $title
     * @param list<string> $columns
     * @param list<string> $words
     * @return string|null
     */
    private function match(Resource $resource, Grid $grid, Model $record, string $title, array $columns, array $words): ?string
    {
        $missing = array_values(array_filter($words, static fn(string $word): bool => mb_stripos($title, $word) === false));

        foreach ($missing === [] ? [] : $columns as $name) {
            $column = $grid->getColumns()[$name] ?? null;

            if ($name === $resource->titleColumn() || $column === null || $column->relation() !== null) {
                continue;
            }

            $value = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(Text::plain($record->{$name})))));

            if (array_any($missing, static fn(string $word): bool => mb_stripos($value, $word) !== false)) {
                return "{$column->getLabel()}: {$this->excerpt($value, $missing)}";
            }
        }

        return null;
    }

    /**
     * Cut long text off, around the first word that is in it
     *
     * @param string $text
     * @param list<string> $words
     * @return string
     */
    private function excerpt(string $text, array $words): string
    {
        $places = array_filter(array_map(static fn(string $word): int|false => mb_stripos($text, $word), $words), is_int(...));
        $start = $places === [] || mb_strlen($text) <= self::EXCERPT ? 0 : max(0, min($places) - 30);

        return ($start > 0 ? '…' : '') . mb_strimwidth(mb_substr($text, $start), 0, self::EXCERPT, '…');
    }

    /**
     * Get the columns to look in, which are those of the table itself unless the grid names others
     *
     * @param Resource $resource
     * @param Grid $grid
     * @return list<string>
     */
    private function columns(Resource $resource, Grid $grid): array
    {
        $chosen = $grid->getQuickSearch() ?? $resource->isInMenu();

        return match (true) {
            is_array($chosen) => $chosen,
            $chosen => array_values(array_filter($grid->getSearchable(), static fn(string $name): bool => !str_contains($name, '.'))),
            default => [],
        };
    }

    /**
     * Get the full-text search of a grid, when it answers and the grid names no other columns to look in
     *
     * @param Resource $resource
     * @param Grid $grid
     * @param string $text
     * @return TextSearch|null
     */
    private function engine(Resource $resource, Grid $grid, string $text): ?TextSearch
    {
        $chosen = $grid->getQuickSearch() ?? $resource->isInMenu();
        $engine = $chosen === true ? app(FullText::class)->of($resource, $grid) : null;

        return $engine?->answers($text) === true ? $engine : null;
    }

    /**
     * Put the rows first whose title is the text, starts with it or contains it
     *
     * @param Builder $query
     * @param string $title
     * @param string $text
     * @return void
     */
    private function rank(Builder $query, string $title, string $text): void
    {
        $column = $query->quoteIdentifier($title);
        $like = $query->getDriver() === 'pgsql' ? 'ILIKE' : 'LIKE';
        $text = Like::escape($query, $text);

        $query->orderByRaw(
            "CASE WHEN {$column} {$like} ? THEN 0 WHEN {$column} {$like} ? THEN 1 WHEN {$column} {$like} ? THEN 2 ELSE 3 END",
            [$text, "{$text}%", "%{$text}%"]
        );
    }

    /**
     * Find the row whose key was typed, such as "932" or "#932"
     *
     * @param Resource $resource
     * @param Grid $grid
     * @param list<string> $words
     * @return Model|null
     */
    private function byKey(Resource $resource, Grid $grid, array $words): ?Model
    {
        $key = ltrim($words[0], '#');

        if (count($words) > 1 || preg_match('/^[1-9]\d{0,17}$/', $key) !== 1) {
            return null;
        }

        try {
            $record = (new GridQuery($resource, $grid))->find($key);
        } catch (\PDOException) {
            return null;
        }

        return $record !== null && (string) $record->getKey() === $key ? ($this->allowed($resource, [$record])[0] ?? null) : null;
    }

    /**
     * Get the rows that the current user may see
     *
     * @param Resource $resource
     * @param list<Model> $rows
     * @return list<Model>
     */
    private function allowed(Resource $resource, array $rows): array
    {
        return array_values(array_filter($rows, fn(Model $record): bool => $this->access->allows($resource, 'view', $record)));
    }

    /**
     * Split the text into words
     *
     * @param string $text
     * @return list<string>
     */
    private function words(string $text): array
    {
        $text = mb_check_encoding($text, 'UTF-8') ? mb_substr(trim($text), 0, self::MAX_LENGTH) : '';

        return array_slice(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_WORDS);
    }

    /**
     * Write the words as a filter of the grid
     *
     * @param list<string> $words
     * @return string
     */
    private function filter(array $words): string
    {
        return implode(' ', array_map(static fn(string $word): string => preg_match('/^(?!(OR|AND)$)[\p{L}\p{N}]+$/u', $word) === 1
            ? $word
            : '"' . addcslashes($word, '"\\') . '"', $words));
    }

    /**
     * Search one resource, without losing the others when it fails
     *
     * @template T
     * @param Resource $resource
     * @param \Closure(): T $search
     * @return T|null
     */
    private function attempt(Resource $resource, \Closure $search): mixed
    {
        try {
            return $search();
        } catch (\RuntimeException $exception) {
            Log::error("Searching \"{$resource->label()}\" failed: {$exception->getMessage()}");

            return null;
        }
    }

    /**
     * Get the words that find a page besides its title, with the English ones in every language
     *
     * @param string $words
     * @param \Closure(): string $title
     * @return string
     */
    private function alsoFound(string $words, \Closure $title): string
    {
        $words = [Words::of(trim($words)), trim($words), Words::untranslated($title)];

        return implode(' ', array_unique(array_filter($words, static fn(string $text): bool => $text !== '' && $text !== $title())));
    }

    /**
     * Describe a page
     *
     * @param string $group
     * @param string $title
     * @param string $icon
     * @param string $url
     * @param string $words
     * @return array<string, string>
     */
    private function place(string $group, string $title, string $icon, string $url, string $words = ''): array
    {
        return ['group' => $group, 'title' => $title, 'icon' => Icon::exists($icon) ? $icon : 'table', 'url' => $url, 'words' => $words];
    }
}
