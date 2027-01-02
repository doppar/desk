<?php

namespace Doppar\Desk\Search;

use Doppar\Compass\Contracts\SearchDriver;
use Doppar\Compass\Drivers\Database\TextEngine;
use Doppar\Compass\Drivers\DatabaseDriver;
use Doppar\Compass\Indexing\SearchIndex;
use Doppar\Compass\Search\Filter;
use Doppar\Compass\Search\Locator;
use Doppar\Compass\Search\SearchRequest;
use Doppar\Compass\Search\SearchResult;
use Doppar\Compass\Search\Terms;
use Doppar\Desk\Grid\GridQuery;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Support\Facades\Log;

final class TextSearch
{
    public const ROWS = 1000;

    private const RANKED = 200;

    /**
     * @var array<string, SearchResult|null>
     */
    private array $results = [];

    private bool $isBroken = false;

    /**
     * @param SearchDriver $driver
     * @param SearchIndex $index
     * @param list<Filter> $filters
     */
    public function __construct(
        private readonly SearchDriver $driver,
        private readonly SearchIndex $index,
        private readonly array $filters = [],
    ) {}

    /**
     * Determine if the search engine can tell the rows with a text, or all rows without it
     *
     * @param string $text
     * @param bool $negated
     * @return bool
     */
    public function answers(string $text, bool $negated = false): bool
    {
        return $this->result($text) !== null && !($negated && $this->isCut($text));
    }

    /**
     * Determine if the search engine found more rows than it hands over
     *
     * @param string $text
     * @return bool
     */
    public function isCut(string $text): bool
    {
        $result = $this->result($text);

        return $result !== null && !$this->isInDatabase() && $result->total > count($result->keys);
    }

    /**
     * Keep the rows with a text, or those without it, when the search engine answers
     *
     * @param Builder $query
     * @param string $text
     * @param bool $negated
     * @return bool
     */
    public function match(Builder $query, string $text, bool $negated = false): bool
    {
        $result = $this->answers($text, $negated) ? $this->result($text) : null;

        if ($result === null) {
            return false;
        }

        $rows = $this->isInDatabase() && $this->termOf($text) !== '' ? $this->matching($text) : array_map(GridQuery::castKey(...), $result->keys);
        $name = $this->index->model->getKeyName();
        $negated ? $query->whereNotIn($name, $rows) : $query->whereIn($name, $rows);

        return true;
    }

    /**
     * Get the keys of the rows that fit a text best, the best first
     *
     * @param string $text
     * @param Builder $rows
     * @return list<int|string>
     */
    public function best(string $text, Builder $rows): array
    {
        if (!$this->isInDatabase()) {
            return array_map(GridQuery::castKey(...), $this->result($text)->keys ?? []);
        }

        $model = $this->index->model;
        $name = $model->getKeyName();
        $rows = $rows->withoutEagerLoad()->select($name);
        $result = $this->attempt(fn(): SearchResult => $this->driver->search($this->index, new SearchRequest(
            $this->termOf($text),
            limit: self::RANKED,
            constraint: static fn(Builder $query): Builder => $query->whereIn("{$model->getTable()}.{$name}", $rows),
        )));

        return array_map(GridQuery::castKey(...), $result->keys ?? []);
    }

    /**
     * Get what the search engine finds, once for every text
     *
     * @param string $text
     * @return SearchResult|null
     */
    private function result(string $text): ?SearchResult
    {
        $term = $this->termOf($text);

        if (array_key_exists($term, $this->results)) {
            return $this->results[$term];
        }

        return $this->results[$term] = match (true) {
            $this->isBroken => null,
            $term === '' => new SearchResult(),
            $this->isInDatabase() => $this->attempt(function () use ($text): SearchResult {
                $this->matching($text);

                return new SearchResult();
            }),
            default => $this->attempt(fn(): SearchResult => $this->driver->search($this->index, new SearchRequest($term, $this->filters, limit: self::ROWS))),
        };
    }

    /**
     * Get a query for the keys of all rows with a text, for an index in the database itself
     *
     * @param string $text
     * @return Builder
     */
    private function matching(string $text): Builder
    {
        $model = $this->index->model;
        $query = $model->newQuery();
        $engine = TextEngine::for($model->getConnection(), (array) config('compass.drivers.' . config('compass.driver', 'database'), []));

        if (!$engine->match($query, $this->index, $this->termOf($text))) {
            $query->whereRaw('1 = 0');
        }

        return $query->select("{$model->getTable()}.{$model->getKeyName()}");
    }

    /**
     * Ask the search engine, and leave it alone for the rest of the request when it does not answer
     *
     * @param \Closure(): SearchResult $search
     * @return SearchResult|null
     */
    private function attempt(\Closure $search): ?SearchResult
    {
        try {
            return $search();
        } catch (\Throwable $exception) {
            $this->isBroken = true;
            Log::error('Full-text search does not work: ' . $exception->getMessage());

            return null;
        }
    }

    /**
     * Get a text as it is sent, or nothing when there is no word in it
     *
     * @param string $text
     * @return string
     */
    private function termOf(string $text): string
    {
        $term = trim(mb_substr($text, 0, Locator::MAX_TERM));

        return Terms::words($term) === [] ? '' : $term;
    }

    /**
     * Determine if the index is in the database, so that no row is left out
     *
     * @return bool
     */
    private function isInDatabase(): bool
    {
        return $this->driver instanceof DatabaseDriver;
    }
}
