<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Facet;
use Doppar\Desk\Grid\Filters\SelectFilter;
use Doppar\Desk\Query\Related;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class Breakdown
{
    private ?string $relation = null;

    private string $column;

    private string $title = '';

    private string $relatedKey = '';

    private ?Model $related = null;

    /**
     * @param Builder $rows
     * @param string $path
     * @param Column|null $shown
     */
    public function __construct(
        private readonly Builder $rows,
        private readonly string $path,
        private readonly ?Column $shown = null,
    ) {
        $dot = strrpos($path, '.');
        $this->column = $path;

        if ($dot === false) {
            return;
        }

        $relation = substr($path, 0, $dot);
        $model = $rows->getModel();

        if (str_contains($relation, '.') || !method_exists($model, $relation)) {
            throw new \LogicException("\"{$path}\" cannot be used here. Only a column or a direct relation such as \"category.name\" can.");
        }

        $model->{$relation}();
        $this->relation = $relation;
        $this->title = substr($path, $dot + 1);
        $this->related = $model->getLastRelationType() === 'bindTo' ? Related::entity($model) : null;
        $this->relatedKey = $model->getLastForeignKey();
        $this->column = $model->getLastLocalKey();
    }

    /**
     * Determine if a row can be in more than one group, such as a post with several tags
     *
     * @return bool
     */
    public function overlaps(): bool
    {
        return $this->relation !== null && $this->related === null;
    }

    /**
     * Get the column that holds the group of a row
     *
     * @return string
     */
    public function column(): string
    {
        return $this->column;
    }

    /**
     * Get the largest groups
     *
     * @param Measure $measure
     * @param int $limit
     * @return list<array{key: string|null, label: string, color: string|null, term: string|null, value: float|null}>
     */
    public function largest(Measure $measure, int $limit): array
    {
        if ($this->overlaps()) {
            return $this->linked($measure, $limit);
        }

        $groups = [];

        foreach ($measure->read($this->rows, ['desk_group' => $this->rows->quoteIdentifier($this->column)], $limit) as $row) {
            $groups[] = ['key' => $row['desk_group'] === null ? null : Text::plain($row['desk_group']), 'value' => $measure->combine([$row])];
        }

        $titles = $this->titles(array_values(array_filter(array_column($groups, 'key'), static fn(?string $key): bool => $key !== null)));

        return array_map(function (array $group) use ($titles): array {
            $key = $group['key'];
            $label = $key === null ? Words::of('None') : ($titles[$key] ?? ($this->related === null ? $key : Words::of('Unknown')));

            return [
                'key' => $key,
                'label' => $label === '' ? Words::of('Empty') : $label,
                'color' => $key !== null && $this->shown instanceof BadgeColumn ? $this->shown->colorOf($key) : null,
                'term' => $this->term($key, $key === null || $this->related === null || isset($titles[$key]) ? $label : null),
                'value' => $group['value'],
            ];
        }, $groups);
    }

    /**
     * Get the groups of a relation in which a row can have many
     *
     * @param Measure $measure
     * @param int $limit
     * @return list<array{key: string|null, label: string, color: string|null, term: string|null, value: float|null}>
     */
    private function linked(Measure $measure, int $limit): array
    {
        if (!$measure->isCount()) {
            throw new \LogicException("Rows with several \"{$this->relation}\" can only be counted.");
        }

        $facet = Facet::ofRelation($this->rows, (string) $this->relation, $this->title);
        $choices = array_filter($facet?->choices('', $limit, true) ?? [], static fn(array $choice): bool => (int) $choice['count'] > 0);

        return array_values(array_map(fn(array $choice): array => [
            'key' => $choice['label'],
            'label' => $choice['label'],
            'color' => null,
            'term' => $this->term($choice['label'], $choice['label']),
            'value' => (float) $choice['count'],
        ], $choices));
    }

    /**
     * Get what people see for the stored values
     *
     * @param list<string> $keys
     * @return array<int|string, string>
     */
    private function titles(array $keys): array
    {
        if ($this->related === null) {
            return $this->shown instanceof BadgeColumn ? array_map(strval(...), $this->shown->getOptions()) : [];
        }

        $titles = [];

        foreach ($keys === [] ? [] : app(Boundary::class)->limitRelated($this->related->newQuery(), $this->rows->getModel())->select($this->relatedKey, $this->title)->whereIn($this->relatedKey, $keys)->get() as $row) {
            $titles[Text::plain($row->{$this->relatedKey})] = Text::plain($row->{$this->title});
        }

        return $titles;
    }

    /**
     * Write a group as a part of a filter, or nothing when the grid cannot filter on it
     *
     * @param string|null $key
     * @param string|null $label
     * @return string|null
     */
    private function term(?string $key, ?string $label): ?string
    {
        $filter = $this->shown?->filter();

        if ($filter === null || $label === null) {
            return null;
        }

        return "{$filter->getName()}:" . match (true) {
            $key === null => 'none',
            $filter instanceof SelectFilter => $filter->token($key),
            default => ($filter->type() === 'text' ? '=' : '') . '"' . addcslashes($label, '"\\') . '"',
        };
    }
}
