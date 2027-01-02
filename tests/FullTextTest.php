<?php

namespace Doppar\Desk\Tests;

use Doppar\Compass\CompassManager;
use Doppar\Desk\Ask\Briefing;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Resource;
use Doppar\Desk\Search\Finder;
use Doppar\Desk\Search\FullText;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\FakeEngine;
use Doppar\Desk\Tests\Support\FoundArticle;
use Doppar\Desk\Tests\Support\FoundResource;
use Phaseolies\Database\Entity\Builder;

final class FullTextTest extends TestCase
{
    private FakeEngine $engine;

    private DeskManager $desk;

    protected function settings(): array
    {
        return ['compass' => ['driver' => 'fake'], 'desk' => ['media' => false, 'history' => ['enabled' => false]]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = new FakeEngine();
        $this->container->instance(CompassManager::class, (new CompassManager())->extend('fake', fn(): FakeEngine => $this->engine));
        app(CompassManager::class)->import(FoundArticle::class);
        FoundResource::$change = null;
        FoundResource::$limit = null;
        AuthorResource::$related = [];
        $this->desk = app(DeskManager::class)->resources([FoundResource::class, AuthorResource::class]);
    }

    private function search(string $filter, ?Resource $resource = null): GridQuery
    {
        $resource ??= new FoundResource();

        return new GridQuery($resource, $resource->getGrid(), $filter);
    }

    /**
     * @return list<int>
     */
    private function found(string $filter, string $sort = ''): array
    {
        $query = $this->search($filter);
        $this->assertSame([], $query->filter()->problems);

        return array_map(intval(...), $query->keys($query->order($sort)));
    }

    public function test_loose_words_are_asked_together(): void
    {
        $this->assertSame([2], $this->found('second status:draft look'));
        $this->assertSame(['second look'], array_unique(array_column($this->engine->asked, 'term')));
        $this->assertSame([], $this->found('second status:active look'));
        $this->assertCount(1, $this->engine->asked);
    }

    public function test_words_can_be_left_out_or_be_alternatives(): void
    {
        $this->assertSame([4, 3, 1], $this->found('-second'));
        $this->assertSame([2, 1], $this->found('second OR first'));
        $this->assertSame([4, 3, 1], $this->found('-(second look)'));
        $this->assertSame([3], $this->found('-second -first -fourth'));
        $this->assertSame([2, 1], $this->found('(second look) OR views:10'));
    }

    public function test_the_best_come_first_unless_somebody_sorts(): void
    {
        $this->engine->keys = ['3', '1', '2'];

        $this->assertSame([3, 1, 2], $this->found('time'));
        $this->assertSame([1, 2, 3], $this->found('time', 'id'));
        $this->assertSame([3, 1], $this->found('time status:active'));
        $this->assertSame(GridQuery::CLOSEST, $this->search('time')->order());
        $this->assertSame('', $this->search('status:active')->order());
        $this->assertSame('', $this->search('-time')->order());
    }

    public function test_only_rows_of_the_resource_are_shown(): void
    {
        FoundResource::$limit = static fn(Builder $query): Builder => $query->where('author_id', 1);
        $this->engine->keys = ['1', '2', '3', '99'];

        $this->assertSame([2, 3], $this->found('time'));
        $this->assertSame(2, $this->search('time')->rows()->count());
    }

    public function test_it_says_when_there_are_too_many_rows(): void
    {
        $this->assertNull($this->search('second')->note());
        $this->assertSame(1000, $this->engine->asked[0]->limit);
        $this->engine->total = 5000;
        $this->assertSame('The search found too many rows and only looks at the best 1,000. Add another word.', $this->search('first')->note());
        $this->assertNotNull($this->search('status:active third')->note());
        $this->assertNull($this->search('status:active')->note());
    }

    public function test_every_row_with_a_word_is_left_out_also_when_there_are_too_many(): void
    {
        $this->engine->keys = ['2'];
        $this->engine->total = 5000;

        $this->assertSame([4, 2], $this->found('-(first OR third)'));
        $this->assertSame([4, 3], $this->found('-(first steps) -second'));
        $this->assertNull($this->search('-second')->note());

        FoundResource::$change = self::withoutColumns(...);
        $this->assertSame(['The search found too many rows and only looks at the best 1,000. Add another word.'], $this->search('-second')->filter()->problems);
        $this->assertSame([], $this->search('second')->filter()->problems);
    }

    public function test_the_columns_are_searched_when_the_engine_is_down(): void
    {
        $this->engine->isDown = true;

        $this->assertSame([2], $this->found('look second'));
        $this->assertSame([3, 2], $this->found('ada'));
        $this->assertCount(1, $this->engine->asked);
        $this->assertNull($this->search('ada')->note());
        $this->assertSame('', $this->search('ada')->order());
        $this->assertSame([2], $this->places('second'));
    }

    public function test_without_columns_it_says_that_the_engine_is_down(): void
    {
        FoundResource::$change = self::withoutColumns(...);
        $this->assertTrue((new FoundResource())->getGrid()->isSearchable());
        $this->assertSame([2], $this->found('second'));
        $this->assertSame([2], $this->places('second'));
        $this->container->instance(FullText::class, new FullText());
        $this->engine->isDown = true;

        $this->assertSame(['Searching does not work right now. Try it again later.'], $this->search('second')->filter()->problems);
        $this->assertSame([], $this->search('status:active')->filter()->problems);
        $this->assertSame([], $this->places('second'));
    }

    public function test_text_without_a_word_finds_nothing(): void
    {
        $this->assertSame([], $this->found('"---"'));
        $this->assertSame([], $this->engine->asked);
    }

    public function test_the_search_from_any_page_uses_it(): void
    {
        $this->engine->keys = ['3', '1'];
        $this->assertSame([3, 1], $this->places('time'));
        FoundResource::$change = static fn(Grid $grid): Grid => $grid->quickSearch(['title']);
        $this->engine->keys = ['1'];
        $this->assertSame([3], $this->places('time'));
        FoundResource::$change = static fn(Grid $grid): Grid => $grid->quickSearch(false);
        $this->assertSame([], $this->places('time'));
    }

    public function test_rows_of_one_row_are_looked_for_in_the_columns(): void
    {
        AuthorResource::$related = [RelatedGrid::make('articles')->resource(FoundResource::class)];
        $related = $this->desk->find('authors:1:articles');
        $this->assertInstanceOf(Resource::class, $related);

        $this->assertSame([2], array_map(intval(...), $this->search('second', $related)->keys('')));
        $this->assertSame([], $this->engine->asked);
    }

    public function test_the_null_driver_turns_it_off(): void
    {
        $this->container->instance(CompassManager::class, (new CompassManager())->extend('fake', static fn() => new \Doppar\Compass\Drivers\NullDriver()));

        $this->assertSame([2], $this->found('second'));
    }

    public function test_an_entity_that_is_not_ready_is_explained(): void
    {
        $resource = new class () extends ArticleResource {
            protected string $entity = Article::class;

            public function grid(Grid $grid): Grid
            {
                return parent::grid($grid)->fullTextSearch();
            }
        };

        $this->expectExceptionMessage('The entity [' . Article::class . '] needs the Searchable trait of Doppar Compass');
        $this->search('second', $resource);
    }

    public function test_the_assistant_knows_that_words_can_be_searched(): void
    {
        $this->assertStringContainsString('searches the whole row', (new Briefing(new FoundResource()))->text());
    }

    private static function withoutColumns(Grid $grid): Grid
    {
        array_map(static fn($column) => $column->searchable(false), $grid->getColumns());

        return $grid;
    }

    /**
     * @return list<int>
     */
    private function places(string $text): array
    {
        $groups = (new Finder($this->desk, app(\Doppar\Desk\Support\Access::class), app(\Doppar\Desk\Media\MediaLibrary::class)))->find($text)['groups'];
        $group = array_find($groups, static fn(array $group): bool => $group['name'] === 'articles');

        return array_map(static fn(array $item): int => (int) substr((string) $item['place'], 9), $group['items'] ?? []);
    }
}
