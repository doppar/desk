<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Grid\Concerns\HasNumberFormat;
use Doppar\Desk\Widgets\Concerns\Measures;
use Doppar\Desk\Widgets\Concerns\ReadsRows;
use Doppar\Desk\Support\Words;

class NumberWidget extends Widget
{
    use HasNumberFormat;
    use Measures;
    use ReadsRows;

    protected bool $compared = true;

    protected bool $lowerIsBetter = false;

    /**
     * Show how the number changed since the period before
     *
     * @param bool $compared
     * @return static
     */
    public function compare(bool $compared = true): static
    {
        $this->compared = $compared;

        return $this;
    }

    /**
     * Treat a lower number as good news, such as for refunds
     *
     * @param bool $lowerIsBetter
     * @return static
     */
    public function lowerIsBetter(bool $lowerIsBetter = true): static
    {
        $this->lowerIsBetter = $lowerIsBetter;

        return $this;
    }

    /**
     * Get the kind of widget for the browser
     *
     * @return string
     */
    public function kind(): string
    {
        return 'number';
    }

    /**
     * Get what the widget shows
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    public function data(Scope $scope): array
    {
        $previous = $this->compared && $this->isDated() ? $scope->previous() : null;

        if ($this->using !== null) {
            $value = $this->number($this->ask($scope->period));
            $before = $previous === null ? null : $this->number($this->ask($previous));
            $resource = $this->resource($scope->desk);

            return $this->describe($value, $before, [], $resource === null ? null : $this->address($scope, $resource, $this->condition($resource, $scope->text)));
        }

        $resource = $this->requireResource($scope);
        $rows = $this->rows($resource, $scope->period);
        $before = $previous === null ? null : $this->measure()->total($this->rows($resource, $previous));
        $trend = $this->dated === null ? [] : (new Timeline($scope->period))->read($rows, $this->dated, $this->measure())[''];
        $value = $this->measure()->isAdditive() && $trend !== [] ? array_sum($trend) : $this->measure()->total($rows);

        return $this->describe($value, $before, $trend, $this->address($scope, $resource, $this->condition($resource, $scope->text)));
    }

    /**
     * Describe the number for the browser
     *
     * @param int|float|null $value
     * @param int|float|null $before
     * @param list<float|null> $trend
     * @param string|null $url
     * @return array<string, mixed>
     */
    private function describe(int|float|null $value, int|float|null $before, array $trend, ?string $url): array
    {
        return [
            'value' => $value === null ? '—' : $this->written($value),
            'change' => $value === null || $before === null ? null : $this->change($value, $before),
            'trend' => $trend,
            'url' => $url,
        ];
    }

    /**
     * Describe the difference with the period before
     *
     * @param int|float $value
     * @param int|float $before
     * @return array{text: string, direction: string, tone: string, before: string}
     */
    private function change(int|float $value, int|float $before): array
    {
        $direction = $value <=> $before;
        $percentage = $before == 0 ? null : abs($value - $before) / abs($before) * 100;

        return [
            'text' => match (true) {
                $direction === 0 => Words::of('No change'),
                $percentage === null => Words::of('New'),
                default => Words::number($percentage, $percentage < 10 && round($percentage, 1) != round($percentage) ? 1 : 0) . '%',
            },
            'direction' => ['down', 'same', 'up'][$direction + 1],
            'tone' => $direction === 0 ? 'neutral' : (($direction > 0) === $this->lowerIsBetter ? 'danger' : 'success'),
            'before' => $this->written($before),
        ];
    }

    /**
     * Read the answer of a callback as a number
     *
     * @param mixed $value
     * @return int|float|null
     */
    private function number(mixed $value): int|float|null
    {
        return is_numeric($value) ? $value + 0 : null;
    }
}
