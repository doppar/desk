<?php

namespace Doppar\Desk\Widgets;

use DateTimeImmutable;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

final class Timeline
{
    public const UNITS = ['hour', 'day', 'week', 'month', 'year'];

    private const MOST = 370;

    /**
     * @var array<string, array{label: string, title: string, term: string}>
     */
    private array $steps = [];

    private string $unit;

    /**
     * @param Period $period
     * @param string|null $unit
     */
    public function __construct(Period $period, ?string $unit = null)
    {
        $days = (int) $period->start->diff($period->end)->days;
        $this->unit = $unit ?? match (true) {
            $days <= 2 => 'hour',
            $days <= 62 => 'day',
            $days <= 190 => 'week',
            $days <= 1830 => 'month',
            default => 'year',
        };

        while ($days * 24 / ['hour' => 1, 'day' => 24, 'week' => 168, 'month' => 720, 'year' => 8760][$this->unit] > self::MOST && $this->unit !== 'year') {
            $this->unit = ['hour' => 'day', 'day' => 'week', 'week' => 'month'][$this->unit] ?? 'year';
        }

        for ($start = $this->first($period->start); $start < $period->end; $start = $start->modify("+1 {$this->unit}")) {
            $this->steps[$this->key($start)] = $this->describe($start, $period);
        }
    }

    /**
     * Get the steps from the first to the last
     *
     * @return list<array{label: string, title: string, term: string}>
     */
    public function steps(): array
    {
        return array_values($this->steps);
    }

    /**
     * Measure the rows of each step, for each value of a column when one is given
     *
     * @param Builder $rows
     * @param string $column
     * @param Measure $measure
     * @param string|null $split
     * @return array<string, list<float|null>>
     */
    public function read(Builder $rows, string $column, Measure $measure, ?string $split = null): array
    {
        $groups = ['desk_day' => $rows->date($column)];

        if ($this->unit === 'hour') {
            $groups['desk_hour'] = $rows->hour($column);
        }

        if ($split !== null) {
            $groups['desk_split'] = $rows->quoteIdentifier($split);
        }

        $found = $split === null ? ['' => []] : [];

        foreach ($measure->read($rows, $groups) as $row) {
            $moment = new DateTimeImmutable((string) $row['desk_day']);
            $moment = $moment->setTime((int) ($row['desk_hour'] ?? 0), 0);
            $found[(string) ($row['desk_split'] ?? '')][$this->key($this->first($moment))][] = $row;
        }

        return array_map(fn(array $parts): array => array_map(
            static fn(string $key): ?float => $measure->combine($parts[$key] ?? []),
            array_map(strval(...), array_keys($this->steps))
        ), $found);
    }

    /**
     * Get the first moment of the step around a moment
     *
     * @param DateTimeImmutable $moment
     * @return DateTimeImmutable
     */
    private function first(DateTimeImmutable $moment): DateTimeImmutable
    {
        return match ($this->unit) {
            'hour' => $moment->setTime((int) $moment->format('G'), 0),
            'week' => $moment->modify('monday this week')->setTime(0, 0),
            'month' => $moment->modify('first day of this month')->setTime(0, 0),
            'year' => $moment->modify('first day of january this year')->setTime(0, 0),
            default => $moment->setTime(0, 0),
        };
    }

    /**
     * Get the name of a step
     *
     * @param DateTimeImmutable $start
     * @return string
     */
    private function key(DateTimeImmutable $start): string
    {
        return $start->format('Y-m-d H');
    }

    /**
     * Describe a step, with the way to write it in a filter
     *
     * @param DateTimeImmutable $start
     * @param Period $period
     * @return array{label: string, title: string, term: string}
     */
    private function describe(DateTimeImmutable $start, Period $period): array
    {
        $from = max($start, $period->start->setTime(0, 0));
        $last = min($start->modify("+1 {$this->unit}"), $period->end)->modify('-1 second');
        $range = $from->format('Y-m-d') . '..' . $last->format('Y-m-d');

        return match ($this->unit) {
            'hour' => ['label' => $start->format('H:i'), 'title' => Words::date($start, 'j M Y, H:i'), 'term' => $start->format('Y-m-d')],
            'week' => ['label' => Words::date($from, 'j M'), 'title' => Words::date($from, 'j M') . ' – ' . Words::date($last, 'j M Y'), 'term' => $range],
            'month' => ['label' => Words::date($start, 'M'), 'title' => Words::date($start, 'F Y'), 'term' => $range],
            'year' => ['label' => $start->format('Y'), 'title' => $start->format('Y'), 'term' => $range],
            default => ['label' => Words::date($start, 'j M'), 'title' => Words::date($start, 'l j F Y'), 'term' => $start->format('Y-m-d')],
        };
    }
}
