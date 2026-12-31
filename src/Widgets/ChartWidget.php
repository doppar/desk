<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Grid\Concerns\HasNumberFormat;
use Doppar\Desk\Resource;
use Doppar\Desk\Widgets\Concerns\Measures;
use Doppar\Desk\Widgets\Concerns\ReadsRows;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

class ChartWidget extends Widget
{
    use HasNumberFormat;
    use Measures;
    use ReadsRows;

    private const MOST_SERIES = 6;

    protected int $width = 2;

    protected ?string $shape = null;

    protected ?string $by = null;

    protected ?string $split = null;

    protected ?string $unit = null;

    protected int $limit = 6;

    /**
     * Draw a line, which happens for a chart over time when nothing else is asked for
     *
     * @return static
     */
    public function line(): static
    {
        $this->shape = 'line';

        return $this;
    }

    /**
     * Draw a column for each step of time
     *
     * @return static
     */
    public function columns(): static
    {
        $this->shape = 'columns';

        return $this;
    }

    /**
     * Draw a bar for each group, which happens for groups when nothing else is asked for
     *
     * @return static
     */
    public function bars(): static
    {
        $this->shape = 'bars';

        return $this;
    }

    /**
     * Draw a ring with a part for each group
     *
     * @return static
     */
    public function ring(): static
    {
        $this->shape = 'ring';

        return $this;
    }

    /**
     * Show a number for each value of a column, such as "status" or "category.name"
     *
     * @param string $column
     * @return static
     */
    public function by(string $column): static
    {
        $this->by = $column;

        return $this;
    }

    /**
     * Draw a line or a part of each column for every value of another column
     *
     * @param string $column
     * @return static
     */
    public function splitBy(string $column): static
    {
        $this->split = $column;

        return $this;
    }

    /**
     * Set the step of time: "hour", "day", "week", "month" or "year"
     *
     * @param string $unit
     * @return static
     */
    public function every(string $unit): static
    {
        if (!in_array($unit, Timeline::UNITS, true)) {
            throw new \InvalidArgumentException("\"{$unit}\" is not a step of time. Use " . implode(', ', Timeline::UNITS) . '.');
        }

        $this->unit = $unit;

        return $this;
    }

    /**
     * Show at most this many groups, with the rest together as one
     *
     * @param int $limit
     * @return static
     */
    public function limit(int $limit): static
    {
        $this->limit = max(1, min(30, $limit));

        return $this;
    }

    /**
     * Get the kind of widget for the browser
     *
     * @return string
     */
    public function kind(): string
    {
        return 'chart';
    }

    /**
     * Get what the widget shows
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    public function data(Scope $scope): array
    {
        return match (true) {
            $this->using !== null => $this->custom($scope),
            $this->by !== null => $this->groups($scope),
            $this->dated !== null => $this->steps($scope),
            default => throw new \LogicException("The chart \"{$this->getLabel()}\" needs over() for time or by() for groups."),
        };
    }

    /**
     * Describe a chart whose numbers come from a callback
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    private function custom(Scope $scope): array
    {
        $answer = (array) $this->ask($scope->period);
        $series = $answer !== [] && array_all($answer, static fn(mixed $values): bool => is_array($values)) ? $answer : ['' => $answer];

        if (count($series) > self::MOST_SERIES) {
            throw new \LogicException("The chart \"{$this->getLabel()}\" has more than " . self::MOST_SERIES . ' series, which nobody can tell apart.');
        }

        $labels = array_values(array_unique(array_map(strval(...), array_merge(...array_values(array_map(array_keys(...), $series))))));
        $read = static fn(array $values): array => array_map(
            static fn(string $label): ?float => is_numeric($values[$label] ?? null) ? (float) $values[$label] : null,
            $labels
        );

        return $this->describe(
            $this->shape ?? 'line',
            array_map(static fn(string $label): array => ['label' => $label, 'title' => $label, 'url' => null], $labels),
            array_map(static fn(int|string $name): array => ['label' => (string) $name, 'color' => null, 'values' => $read($series[$name])], array_keys($series)),
            null,
        );
    }

    /**
     * Describe a chart with a number for each group
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    private function groups(Scope $scope): array
    {
        $shape = $this->shape ?? 'bars';
        $measure = $this->measure();
        $resource = $this->requireResource($scope);
        $rows = $this->rows($resource, $scope->period);
        $breakdown = $this->breakdown($resource, $rows, (string) $this->by);

        if ($this->split !== null) {
            throw new \LogicException("The chart \"{$this->getLabel()}\" can only be split over time.");
        }

        if ($shape === 'ring' && ($breakdown->overlaps() || !$measure->isAdditive())) {
            throw new \LogicException("The parts of \"{$this->getLabel()}\" do not add up to a whole. Use bars() instead of ring().");
        }

        $groups = $breakdown->largest($measure, $this->limit + 1);
        $isCut = count($groups) > $this->limit;
        $groups = array_slice($groups, 0, $this->limit);
        $steps = array_map(fn(array $group): array => [
            'label' => $group['label'],
            'title' => $group['label'],
            'url' => $group['term'] === null ? null : $this->address($scope, $resource, $this->condition($resource, $scope->text, $group['term'])),
        ], $groups);
        $values = array_column($groups, 'value');
        $colors = array_column($groups, 'color');

        if ($isCut && $measure->isAdditive() && !$breakdown->overlaps()) {
            $steps[] = ['label' => Words::of('Other'), 'title' => Words::of('Other'), 'isRest' => true, 'url' => null];
            $values[] = (float) $measure->total($rows) - array_sum($values);
            $colors[] = null;
        }

        return $this->describe(
            $shape,
            $steps,
            [['label' => $this->getLabel(), 'color' => null, 'values' => $values]],
            $this->address($scope, $resource, $this->condition($resource, $scope->text)),
            array_filter($colors) === [] ? [] : $colors,
        );
    }

    /**
     * Describe a chart over time
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    private function steps(Scope $scope): array
    {
        $resource = $this->requireResource($scope);
        $rows = $this->rows($resource, $scope->period);
        $timeline = new Timeline($scope->period, $this->unit);
        $isLinked = $this->dateFilter($resource) !== null;
        $steps = array_map(fn(array $step): array => [
            'label' => $step['label'],
            'title' => $step['title'],
            'url' => $isLinked ? $this->address($scope, $resource, $this->condition($resource, $step['term'])) : null,
        ], $timeline->steps());

        return $this->describe(
            $this->shape ?? 'line',
            $steps,
            $this->split === null
                ? [['label' => $this->getLabel(), 'color' => null, 'values' => $timeline->read($rows, (string) $this->dated, $this->measure())['']]]
                : $this->series($resource, $rows, $timeline),
            $this->address($scope, $resource, $this->condition($resource, $scope->text)),
        );
    }

    /**
     * Get a line for each of the largest groups, and one for the rest
     *
     * @param Resource $resource
     * @param Builder $rows
     * @param Timeline $timeline
     * @return list<array{label: string, color: string|null, values: list<float|null>}>
     */
    private function series(Resource $resource, Builder $rows, Timeline $timeline): array
    {
        $measure = $this->measure();
        $breakdown = $this->breakdown($resource, $rows, (string) $this->split);

        if ($breakdown->overlaps()) {
            throw new \LogicException("The chart \"{$this->getLabel()}\" cannot be split by \"{$this->split}\", because a row can have several.");
        }

        $most = min($this->limit, self::MOST_SERIES - 1);
        $groups = $breakdown->largest($measure, $most + 1);
        $hasMore = count($groups) > $most || array_any($groups, static fn(array $group): bool => $group['key'] === null);
        $groups = array_slice(array_values(array_filter($groups, static fn(array $group): bool => $group['key'] !== null)), 0, $most);
        $date = (string) $this->dated;
        $found = $groups === [] ? [] : $timeline->read((clone $rows)->whereIn($breakdown->column(), array_column($groups, 'key')), $date, $measure, $breakdown->column());
        $empty = array_fill(0, count($timeline->steps()), $measure->isAdditive() ? 0.0 : null);
        $series = array_map(static fn(array $group): array => [
            'label' => $group['label'],
            'color' => $group['color'],
            'values' => $found[$group['key']] ?? $empty,
        ], $groups);

        if ($hasMore && $measure->isAdditive()) {
            $rest = $timeline->read($rows, $date, $measure)[''];

            foreach ($series as $line) {
                $rest = array_map(static fn(?float $all, ?float $part): float => (float) $all - (float) $part, $rest, $line['values']);
            }

            $series[] = ['label' => Words::of('Other'), 'isRest' => true, 'color' => null, 'values' => $rest];
        }

        return $series;
    }

    /**
     * Prepare the groups of a column
     *
     * @param Resource $resource
     * @param Builder $rows
     * @param string $path
     * @return Breakdown
     */
    private function breakdown(Resource $resource, Builder $rows, string $path): Breakdown
    {
        return new Breakdown($rows, $path, $resource->getGrid()->getColumns()[$path] ?? null);
    }

    /**
     * Describe the chart for the browser
     *
     * @param string $shape
     * @param list<array{label: string, title: string, url: string|null}> $steps
     * @param list<array{label: string, color: string|null, values: list<float|null>}> $series
     * @param string|null $url
     * @param list<string|null> $colors
     * @return array<string, mixed>
     */
    private function describe(string $shape, array $steps, array $series, ?string $url, array $colors = []): array
    {
        return [
            'shape' => $shape,
            'steps' => $steps,
            'series' => $series,
            'colors' => $colors,
            'isAdditive' => $this->using !== null || $this->measure()->isAdditive(),
            'format' => ['prefix' => $this->prefix, 'suffix' => $this->suffix, 'decimals' => $this->decimals],
            'url' => $url,
        ];
    }
}
