<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Query\Related;
use Doppar\Desk\Query\Unordered;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\BaseBuilder;

final readonly class Facet
{
    private const TOTAL = 'desk_total';

    /**
     * @param Builder $rows
     * @param Model $related
     * @param string $title
     * @param string $relatedKey
     * @param BaseBuilder|null $links
     * @param string $linkKey
     */
    private function __construct(
        private Builder $rows,
        private Model $related,
        private string $title,
        private string $relatedKey,
        private ?BaseBuilder $links,
        private string $linkKey,
    ) {}

    /**
     * Count the rows of each value of a column
     *
     * @param Builder $rows
     * @param string $column
     * @return array<int|string, int>
     */
    public static function ofColumn(Builder $rows, string $column): array
    {
        return self::count($rows, $column);
    }

    /**
     * Prepare the counts of a relation, or nothing when the relation cannot be counted
     *
     * @param Builder $rows
     * @param string $relation
     * @param string $title
     * @return self|null
     */
    public static function ofRelation(Builder $rows, string $relation, string $title): ?self
    {
        $model = $rows->getModel();

        if (str_contains($relation, '.') || !method_exists($model, $relation)) {
            return null;
        }

        $model->{$relation}();
        $related = Related::entity($model);

        return match ($model->getLastRelationType()) {
            'bindToMany' => self::throughPivot($rows, $model, $related, $title),
            'bindTo' => new self($rows, $related, $title, $model->getLastForeignKey(), clone $rows, $model->getLastLocalKey()),
            default => new self($rows, $related, $title, $related->getKeyName(), null, ''),
        };
    }

    /**
     * Get the related rows to pick from, the most used ones first
     *
     * @param string $search
     * @param int $limit
     * @param bool $counted
     * @return list<array{label: string, count: int|null}>
     */
    public function choices(string $search, int $limit, bool $counted): array
    {
        if (!$counted || $this->links === null) {
            return array_map(
                static fn(string $label): array => ['label' => $label, 'count' => null],
                array_values(array_unique($this->titles($search, $limit)))
            );
        }

        $titles = $search === '' ? null : $this->titles($search, $limit);
        $counts = $titles === [] ? [] : self::count($this->links, $this->linkKey, $titles === null ? null : array_keys($titles), $limit);
        $titles ??= $counts === [] ? [] : $this->titles('', $limit, array_keys($counts));
        $choices = [];

        foreach ($titles as $key => $title) {
            $choices[$title] = ($choices[$title] ?? 0) + ($counts[$key] ?? 0);
        }

        if ($search === '' && count($choices) < $limit) {
            foreach ($this->titles('', $limit) as $title) {
                $choices[$title] ??= 0;
            }
        }

        arsort($choices);

        return array_map(
            static fn(int|string $label, int $count): array => ['label' => (string) $label, 'count' => $count],
            array_keys(array_slice($choices, 0, $limit, true)),
            array_values(array_slice($choices, 0, $limit, true))
        );
    }

    /**
     * Prepare the counts of a many-to-many relation
     *
     * @param Builder $rows
     * @param Model $model
     * @param Model $related
     * @param string $title
     * @return self
     */
    private static function throughPivot(Builder $rows, Model $model, Model $related, string $title): self
    {
        $links = (new Database($model->getConnectionName()))
            ->bucket((string) $model->getLastPivotTable())
            ->whereIn($model->getLastForeignKey(), (clone $rows)->select($model->getKeyName()));

        return new self($rows, $related, $title, $related->getKeyName(), $links, (string) $model->getLastRelatedKey());
    }

    /**
     * Get the titles of related rows by their key
     *
     * @param string $search
     * @param int $limit
     * @param list<int|string>|null $keys
     * @return array<int|string, string>
     */
    private function titles(string $search, int $limit, ?array $keys = null): array
    {
        $boundary = app(Boundary::class);
        $query = $this->related->newQuery();
        $query = $keys === null ? $boundary->limit($query) : $boundary->limitRelated($query, $this->rows->getModel());
        $query->select($this->relatedKey, $this->title)->whereNotNull($this->title);

        if ($keys !== null) {
            $query->whereIn($this->relatedKey, $keys);
        }

        if ($search !== '') {
            $query->whereLike($this->title, '%' . Like::escape($query, $search) . '%');
        }

        $titles = [];

        foreach ($query->orderBy($this->title)->limit($limit)->get() as $row) {
            $titles[$row->{$this->relatedKey}] = Text::plain($row->{$this->title});
        }

        return $titles;
    }

    /**
     * Count the rows of a query by one column
     *
     * @param BaseBuilder $query
     * @param string $column
     * @param list<int|string>|null $values
     * @param int|null $limit
     * @return array<int|string, int>
     */
    private static function count(BaseBuilder $query, string $column, ?array $values = null, ?int $limit = null): array
    {
        $query = Unordered::copy($query);
        $query->select($column)->selectRaw('COUNT(*) as ' . self::TOTAL)->whereNotNull($column)->groupBy($column);

        if ($values !== null) {
            $query->whereIn($column, $values);
        }

        if ($limit !== null) {
            $query->orderByRaw('COUNT(*) DESC')->limit($limit);
        }

        $counts = [];

        foreach ($query->get() as $row) {
            $row = is_array($row) ? $row : (array) ($row instanceof Model ? $row->getAttributes() : $row);
            $counts[Text::plain($row[$column])] = (int) $row[self::TOTAL];
        }

        return $counts;
    }
}
