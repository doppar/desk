<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Support\Period;
use PHPUnit\Framework\Attributes\DataProvider;

final class FilterTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: list<int>}>
     */
    public static function filters(): array
    {
        return array_map(static fn(array $case): array => $case, [
            'nothing' => ['', [1, 2, 3, 4]],
            'word' => ['first', [1]],
            'words' => ['second look', [2]],
            'phrase' => ['"look second"', []],
            'relation word' => ['hopper', [1]],
            'many relation word' => ['php', [1, 2]],
            'negated word' => ['-php', [3, 4]],
            'quote inside' => ['"\"one\""', [4]],
            'option' => ['status:active', [1, 3]],
            'options' => ['status:active,draft', [1, 2, 3]],
            'stored value' => ['status:0', [2]],
            'negated option keeps empty' => ['-status:active', [2, 4]],
            'none' => ['status:none', [4]],
            'any' => ['status:any', [1, 2, 3]],
            'negated any' => ['-status:any', [4]],
            'number' => ['views:10,40', [1, 4]],
            'above' => ['views:>40', [2]],
            'at least' => ['views:>=40', [2, 4]],
            'between' => ['views:10..40', [1, 4]],
            'open range' => ['views:..40', [1, 4]],
            'negated range' => ['-views:10..40', [2, 3]],
            'negated above' => ['-views:>40', [1, 3, 4]],
            'day' => ['created-at:2026-12-30', [2]],
            'month' => ['created-at:2026-12', [1, 2]],
            'year' => ['created-at:2025', [3]],
            'two periods' => ['created-at:2025,2026-12-01', [1, 3]],
            'after' => ['created-at:>2025', [1, 2]],
            'until' => ['created-at:<=2026-12-01', [1, 3]],
            'date range' => ['created-at:2025-06..2026-12-01', [1, 3]],
            'negated date' => ['-created-at:2026', [3, 4]],
            'text' => ['title:st', [1]],
            'text start' => ['title:f*', [1, 4]],
            'text end' => ['title:*time', [3]],
            'text exact' => ['title:="First steps"', [1]],
            'negated text' => ['-title:first', [2, 3, 4]],
            'relation' => ['author:Ada', [2, 3]],
            'relations' => ['author:Ada,"Grace Hopper"', [1, 2, 3]],
            'negated relation' => ['-author:Ada', [1, 4]],
            'no relation' => ['author:none', [4]],
            'many relation' => ['labels:News', [1]],
            'no many relation' => ['labels:none', [3, 4]],
            'or' => ['status:draft OR views:40', [2, 4]],
            'and before or' => ['status:active views:10 OR status:draft', [1, 2]],
            'group' => ['(status:draft OR views:10) labels:PHP', [1, 2]],
            'negated group' => ['-(status:draft OR views:10)', [3, 4]],
            'negated and group' => ['-(status:active views:10)', [2, 3, 4]],
            'unfinished' => ['status: views:>', [1, 2, 3, 4]],
            'open bracket' => ['(status:draft', [2]],
            'open quote' => ['"first st', [1]],
            'only or' => ['OR OR', [1, 2, 3, 4]],
        ]);
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('filters')]
    public function test_it_finds_the_rows(string $filter, array $expected): void
    {
        $this->assertSame($expected, $this->ids($filter));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function problems(): array
    {
        return [
            'unknown field' => ['statu:active', 'Did you mean "status"?'],
            'address' => ['http://example.com', 'Put the text in quotes'],
            'unknown option' => ['status:deleted', 'no option "deleted"'],
            'compared option' => ['status:>active', 'cannot be compared'],
            'not a number' => ['views:many', 'needs a number'],
            'not a date' => ['created-at:2026-02-31', 'needs a date'],
            'two compared values' => ['views:>1,2', 'one value only'],
            'closing bracket' => ['first)', 'closing bracket'],
            'too deep' => [str_repeat('(', 20) . 'a', 'too many groups'],
            'too long' => [str_repeat('a', 2001), 'too long'],
            'too many' => [str_repeat('a ', 61), 'too many conditions'],
            'broken text' => ["\xff", 'cannot be read'],
        ];
    }

    #[DataProvider('problems')]
    public function test_it_explains_problems(string $filter, string $message): void
    {
        $this->assertStringContainsString($message, implode(' ', $this->query($filter)->filter()->problems));
    }

    public function test_a_filter_with_problems_is_never_applied(): void
    {
        $this->expectException(\LogicException::class);
        $this->query('statu:active')->rows();
    }

    public function test_values_are_bound(): void
    {
        $this->assertSame([], $this->ids('title:="\' OR 1=1 --"'));
        $this->assertSame([], $this->ids('author:"\') OR 1=1 --"'));
    }

    public function test_periods(): void
    {
        $now = new \DateTimeImmutable('2026-12-30 15:00:00');
        $read = static function (string $text) use ($now): ?string {
            $period = Period::parse($text, $now);

            return $period === null ? null : $period->start->format('Y-m-d') . ' ' . $period->end->format('Y-m-d');
        };

        $this->assertSame('2026-12-30 2026-12-31', $read('today'));
        $this->assertSame('2026-12-24 2026-12-31', $read('last-7-days'));
        $this->assertSame('2026-12-28 2027-01-04', $read('this-week'));
        $this->assertSame('2026-11-01 2026-12-01', $read('last-month'));
        $this->assertSame('2026-01-01 2027-01-01', $read('this-year'));
        $this->assertSame('2024-02-01 2024-03-01', $read('2024-02'));
        $this->assertNull($read('2024-13'));
        $this->assertNull($read('soon'));
    }
}
