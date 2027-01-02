<?php

namespace Doppar\Desk\Grid;

use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\MeaningFilter;
use Doppar\Desk\Query\Compiler;
use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;
use Doppar\Desk\Query\ParsedFilter;
use Doppar\Desk\Query\Parser;
use Doppar\Desk\Query\Ranked;
use Doppar\Desk\Query\Related;
use Doppar\Desk\Query\Unordered;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Search\FullText;
use Doppar\Desk\Search\TextSearch;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\BaseBuilder;

final class GridQuery
{
    public const CLOSEST = '~closest';

    /**
     * @var array<string, Filter>
     */
    private array $filters;

    private Compiler $compiler;

    private ParsedFilter $filter;

    private ?TextSearch $engine;

    /**
     * @param Resource $resource
     * @param Grid $grid
     * @param string $filter
     */
    public function __construct(
        private readonly Resource $resource,
        private readonly Grid $grid,
        string $filter = '',
    ) {
        $this->filters = $grid->getFilters();
        $this->engine = app(FullText::class)->of($resource, $grid);
        $this->compiler = new Compiler($this->filters, $grid->getSearchable(), $this->engine);
        $this->filter = $this->compiler->check((new Parser())->parse($filter));
    }

    /**
     * Get the filter as it was understood
     *
     * @return ParsedFilter
     */
    public function filter(): ParsedFilter
    {
        return $this->filter;
    }

    /**
     * Get the filters of the grid
     *
     * @return array<string, Filter>
     */
    public function filters(): array
    {
        return $this->filters;
    }

    /**
     * Get what to sort by: the column that was asked for, or the best first after a search, or the usual column
     *
     * @param string $asked
     * @return string
     */
    public function order(string $asked = ''): string
    {
        return match (true) {
            ($this->grid->getColumns()[ltrim($asked, '-')] ?? null)?->isSortable() === true => $asked,
            $this->meant() !== null, $this->ranked() !== '' => self::CLOSEST,
            default => $this->grid->getSort(),
        };
    }

    /**
     * Get the loose words of the filter, when the grid can look for their meaning instead
     *
     * @return string
     */
    public function words(): string
    {
        return array_any($this->filters, static fn(Filter $filter): bool => $filter instanceof MeaningFilter) ? $this->loose() : '';
    }

    /**
     * Get what people should know about the rows that were found
     *
     * @return string|null
     */
    public function note(): ?string
    {
        return $this->compiler->note($this->filter);
    }

    /**
     * Get the loose words that every row has to fit
     *
     * @return string
     */
    private function loose(): string
    {
        return $this->filter->isValid() ? Compiler::loose($this->filter->node) : '';
    }

    /**
     * Get the loose words when a search engine says which rows fit them best
     *
     * @return string
     */
    private function ranked(): string
    {
        if ($this->engine === null) {
            return '';
        }

        $text = $this->loose();

        return $text !== '' && $this->engine->answers($text) ? $text : '';
    }

    /**
     * Get the condition that every row has to be about
     *
     * @return Condition|null
     */
    private function meant(): ?Condition
    {
        $node = $this->filter->isValid() ? $this->filter->node : null;

        return array_find(
            $node instanceof AllOf ? $node->children : [$node],
            fn(?Node $child): bool => $child instanceof Condition && ($this->filters[$child->field] ?? null) instanceof MeaningFilter
        );
    }

    /**
     * Get the rows that meet the filter, in no particular order
     *
     * @return Builder
     */
    public function rows(): Builder
    {
        return $this->compiler->apply($this->resource->records(), $this->filter);
    }

    /**
     * Get the rows of one page, and one more when another page follows
     *
     * @param list<Column> $columns
     * @param string $sort
     * @param int $page
     * @param int $perPage
     * @return list<Model>
     */
    public function page(array $columns, string $sort, int $page, int $perPage): array
    {
        $query = $this->load($this->rows(), $columns);
        $this->sort($query, $sort);

        $rows = array_values($query->limit($perPage + 1)->offset(($page - 1) * $perPage)->get()->all());
        app(Roles::class)->load($rows);
        $this->resource->prepare($rows);

        return $rows;
    }

    /**
     * Get the keys of all rows that meet the filter, or of those that were picked
     *
     * @param string $sort
     * @param list<string> $picked
     * @return list<int|string>
     */
    public function keys(string $sort, array $picked = []): array
    {
        $query = $picked === []
            ? $this->rows()
            : $this->resource->records()->whereIn($this->keyName(), array_map($this->castKey(...), $picked));
        $this->sort($query, $sort);
        $keys = [];
        $query->withoutEagerLoad()->select($this->keyName())->cursor(static function (Model $record) use (&$keys): void {
            $key = $record->getKey();

            if ($key !== null) {
                $keys[] = $key;
            }
        });

        return $keys;
    }

    /**
     * Get the rows with these keys, in the same order
     *
     * @param list<int|string> $keys
     * @param list<Column> $columns
     * @return list<Model>
     */
    public function records(array $keys, array $columns): array
    {
        $rows = array_fill_keys($keys, null);

        foreach ($this->load($this->resource->records(), $columns)->whereIn($this->keyName(), $keys)->get() as $record) {
            $rows[$record->getKey()] = $record;
        }

        $rows = array_values(array_filter($rows));
        app(Roles::class)->load($rows);
        $this->resource->prepare($rows);

        return $rows;
    }

    /**
     * Get the totals of all rows that meet the filter
     *
     * @param array<string, Total> $totals
     * @return array<string, mixed>
     */
    public function totals(array $totals): array
    {
        $columns = $this->grid->getColumns();
        $query = Unordered::copy($this->rows()->withoutEagerLoad());
        $places = [];
        $values = [];

        foreach ($totals as $name => $total) {
            $summary = $columns[$name]->getSummary();

            if ($total === Total::Own) {
                $values[$name] = $summary === null ? null : $summary($this->rows());

                continue;
            }

            if ($columns[$name]->relation() !== null) {
                throw new \LogicException("The column \"{$name}\" cannot have a total, because its value comes from another table.");
            }

            $counts = $columns[$name]->counts();
            $places[$name] = 'desk_total_' . count($places);
            [$value, $bindings] = $counts === null ? [$query->quoteIdentifier($name), []] : $this->countOf($query, $counts);
            $query->selectRaw("{$total->expression($value)} as {$places[$name]}", $bindings);
        }

        if ($places !== []) {
            $row = array_values($query->get()->all())[0] ?? null;
            $found = $row instanceof Model ? $row->getAttributes() : (array) $row;
            $values += array_map(static fn(string $place): mixed => $found[$place] ?? null, $places);
        }

        return $values;
    }

    /**
     * Find one row of the resource
     *
     * @param string $key
     * @param list<Column> $columns
     * @return Model|null
     */
    public function find(string $key, array $columns = []): ?Model
    {
        if ($key === '') {
            return null;
        }

        $record = $this->load($this->resource->records(), $columns)
            ->where($this->keyName(), $this->castKey($key))
            ->first();

        return $record instanceof Model ? $record : null;
    }

    /**
     * Get the options of a filter, counted among the rows that meet the other filters
     *
     * @param string $name
     * @param string $search
     * @return list<array{value: string, label: string, count: int|null, color: string|null, icon: string|null}>
     */
    public function choices(string $name, string $search = ''): array
    {
        if (!isset($this->filters[$name])) {
            return [];
        }

        $others = $this->filter->isValid() ? $this->filter->without($name) : new ParsedFilter(null);

        return $this->filters[$name]->choices(
            $this->compiler->apply($this->resource->records(), $others),
            $search,
            $this->grid->isCounted()
        );
    }

    /**
     * Get the name of the primary key
     *
     * @return string
     */
    public function keyName(): string
    {
        return $this->resource->newEntity()->getKeyName();
    }

    /**
     * Get a key of the browser in the type of the database
     *
     * @param string $key
     * @return int|string
     */
    public static function castKey(string $key): int|string
    {
        return preg_match('/^(0|[1-9]\d{0,17})$/', $key) === 1 ? (int) $key : $key;
    }

    /**
     * Load what the columns need together with the rows
     *
     * @param Builder $query
     * @param list<Column> $columns
     * @return Builder
     */
    private function load(Builder $query, array $columns): Builder
    {
        $relations = [];
        $counts = [];

        foreach ($columns as $column) {
            $relations[] = $column->relation();
            $counts[] = $column->counts();
        }

        $limit = app(Boundary::class)->forRelated($query->getModel());

        foreach (array_unique(array_filter($relations)) as $relation) {
            $query->embed($relation, $limit);
        }

        foreach (array_unique(array_filter($counts)) as $relation) {
            $query->embedCount($relation, $limit);
        }

        return $query;
    }

    /**
     * Sort a query, always with the primary key at the end so that pages do not overlap
     *
     * @param Builder $query
     * @param string $sort
     * @return void
     */
    private function sort(Builder $query, string $sort): void
    {
        $key = $this->keyName();
        $descending = str_starts_with($sort, '-');
        $name = ltrim($sort, '-');
        $column = $this->grid->getColumns()[$name] ?? null;
        $direction = $descending ? 'DESC' : 'ASC';
        $sequence = $this->resource->sequence($this->grid);
        $meant = $sort === self::CLOSEST ? $this->meant() : null;

        if ($meant !== null) {
            $this->sortByCloseness($query, $meant);

            return;
        }

        if ($sort === self::CLOSEST && $this->engine !== null && $this->ranked() !== '') {
            Ranked::sort($query, $key, $this->engine->best($this->ranked(), $this->rows()));

            return;
        }

        if ($sequence !== null && $sequence->column() === $name) {
            $sequence->sort($query, $direction);
            $query->orderBy($key, $direction);

            return;
        }

        if ($name === '' || $name === $key) {
            $query->orderBy($key, $sort === '' ? 'DESC' : $direction);

            return;
        }

        [$count, $bindings] = $column?->counts() === null ? ['', []] : $this->countOf($query, $column->counts());

        match (true) {
            $column === null => $query->orderBy($name, $direction),
            $count !== '' => $query->orderByRaw("{$count} {$direction}", $bindings),
            $column->relation() !== null => $this->sortByRelation($query, $column, $direction),
            default => $query->orderBy($name, $direction),
        };

        $query->orderBy($key, $direction);
    }

    /**
     * Sort by how close the meaning of a row is, the closest first
     *
     * @param Builder $query
     * @param Condition $condition
     * @return void
     */
    private function sortByCloseness(Builder $query, Condition $condition): void
    {
        $filter = $this->filters[$condition->field];
        Ranked::sort($query, $this->keyName(), $filter instanceof MeaningFilter ? $filter->closest($condition) : []);
    }

    /**
     * Write the number of related rows in SQL
     *
     * @param Builder|BaseBuilder $query
     * @param string $relation
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function countOf(Builder|BaseBuilder $query, string $relation): array
    {
        $model = $this->resource->newEntity();
        $model->{$relation}();
        $related = Related::entity($model);
        $quote = $query->quoteIdentifier(...);
        $isPivot = $model->getLastRelationType() === 'bindToMany';
        $rows = $quote('desk_rows');
        $counted = $quote('desk_related');
        $table = $quote($related->getTable());
        $foreignKey = $quote($model->getLastForeignKey());
        $deletedAt = $related->getSoftDeleteColumn();

        $from = $isPivot
            ? "{$quote((string) $model->getLastPivotTable())} AS {$rows} INNER JOIN {$table} AS {$counted}"
                . " ON {$counted}.{$quote($related->getKeyName())} = {$rows}.{$quote((string) $model->getLastRelatedKey())}"
            : "{$table} AS {$counted}";
        $link = ($isPivot ? $rows : $counted) . ".{$foreignKey} = {$quote($model->getTable())}."
            . $quote($isPivot ? $model->getKeyName() : $model->getLastLocalKey());
        $kept = $deletedAt === null ? '' : " AND {$counted}.{$quote($deletedAt)} IS NULL";
        [$limit, $bindings] = $this->limitOf($model, $related, "{$counted}.{$quote($related->getKeyName())}");

        return ["(SELECT COUNT(*) FROM {$from} WHERE {$link}{$kept}{$limit})", $bindings];
    }

    /**
     * Write in SQL that a related row has to be one of the company that is open
     *
     * @param Model $model
     * @param Model $related
     * @param string $key
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function limitOf(Model $model, Model $related, string $key): array
    {
        $limit = app(Boundary::class)->forRelated($model);

        if ($limit === null) {
            return ['', []];
        }

        ['sql' => $all] = $related->newQuery()->select($related->getKeyName())->debug();
        ['sql' => $here, 'bindings' => $bindings] = $limit($related->newQuery())->select($related->getKeyName())->debug();

        return $here === $all ? ['', []] : [" AND {$key} IN ({$here})", $bindings];
    }

    /**
     * Sort by a column of the row that each row belongs to
     *
     * @param Builder $query
     * @param Column $column
     * @param string $direction
     * @return void
     */
    private function sortByRelation(Builder $query, Column $column, string $direction): void
    {
        $model = $this->resource->newEntity();
        $relation = (string) $column->relation();

        if (!str_contains($relation, '.') && method_exists($model, $relation)) {
            $model->{$relation}();
        }

        if (str_contains($relation, '.') || $model->getLastRelationType() !== 'bindTo') {
            throw new \LogicException("The column \"{$column->getName()}\" cannot be sorted. Only a relation defined with bindTo can.");
        }

        $related = Related::entity($model);
        $table = $related->getTable();
        $alias = 'desk_sort';
        $quote = $query->quoteIdentifier(...);
        [$limit, $bindings] = $this->limitOf($model, $related, "{$quote($alias)}.{$quote($related->getKeyName())}");

        $query->orderByRaw(
            "(SELECT {$quote($alias)}.{$quote($column->attribute())} FROM {$quote($table)} AS {$quote($alias)}"
            . " WHERE {$quote($alias)}.{$quote($model->getLastForeignKey())} = {$quote($model->getTable())}.{$quote($model->getLastLocalKey())}{$limit}) {$direction}",
            $bindings
        );
    }
}
