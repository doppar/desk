<?php

namespace Doppar\Desk\Tests;

use Closure;
use Doppar\Desk\Query\Related;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\Author;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use PHPUnit\Framework\Attributes\DataProvider;

final class RelatedTest extends TestCase
{
    /**
     * @return array<string, array{class-string<Model>, string, Closure|null}>
     */
    public static function relations(): array
    {
        $named = static fn(string $name): Closure => static fn(Builder $query) => $query->where('name', $name);

        return [
            'belongs to' => [Article::class, 'author', $named('Ada')],
            'belongs to anybody' => [Article::class, 'author', null],
            'many to many' => [Article::class, 'labels', $named('PHP')],
            'many to many at all' => [Article::class, 'labels', null],
            'has many' => [Author::class, 'articles', static fn(Builder $query) => $query->where('status', 0)],
            'with conditions of its own' => [Article::class, 'popularLabels', null],
            'nested' => [Article::class, 'author.articles', static fn(Builder $query) => $query->where('status', 0)],
            'either of two' => [Article::class, 'labels', static fn(Builder $query) => $query->where('name', 'News')->orWhere('name', 'PHP')],
        ];
    }

    /**
     * @param class-string<Model> $class
     */
    #[DataProvider('relations')]
    public function test_it_finds_the_same_rows_as_the_framework(string $class, string $relation, ?Closure $match): void
    {
        foreach ([true, false] as $present) {
            $expected = (new $class())->newQuery();
            $present ? $expected->present($relation, $match) : $expected->absent($relation, $match);

            $query = (new $class())->newQuery();
            Related::apply($query, $relation, $match, $present);

            $this->assertSame($this->keys($expected), $this->keys($query));
        }
    }

    public function test_the_related_rows_are_read_once(): void
    {
        $query = (new Article())->newQuery();
        Related::apply($query, 'labels');

        $this->assertStringNotContainsString('EXISTS', (string) $query->toSql());
    }

    /**
     * @return list<int>
     */
    private function keys(Builder $query): array
    {
        return array_map(static fn(Model $model): int => (int) $model->getKey(), array_values($query->orderBy('id')->get()->all()));
    }
}
