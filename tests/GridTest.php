<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\Grid\Columns\BadgeColumn;
use Doppar\Desk\Grid\Columns\TextColumn;
use Doppar\Desk\Grid\Filters\SelectFilter;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Views\ViewStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;

final class GridTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: list<int>}>
     */
    public static function sorts(): array
    {
        return [
            'default' => ['', [4, 3, 2, 1]],
            'column' => ['title', [1, 4, 2, 3]],
            'column down' => ['-views', [2, 4, 1, 3]],
            'relation' => ['-author.name', [1, 3, 2, 4]],
            'count' => ['-labels', [1, 2, 4, 3]],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('sorts')]
    public function test_it_sorts(string $sort, array $expected): void
    {
        $rows = array_map(static fn(Model $row): int => (int) $row->getKey(), $this->query()->page(array_values((new ArticleResource())->getGrid()->getColumns()), $sort, 1, 25));

        if (str_starts_with((string) getenv('DESK_TEST_DSN'), 'pgsql:')) {
            $empty = ['views' => [3], 'author.name' => [4]][ltrim($sort, '-')] ?? [];
            [$rows, $expected] = [array_diff($rows, $empty), array_diff($expected, $empty)];
        }

        $this->assertSame(array_values($expected), array_values($rows));
    }

    public function test_a_page_has_one_row_more_when_another_follows(): void
    {
        $this->assertCount(3, $this->query()->page([], 'id', 1, 2));
        $this->assertCount(2, $this->query()->page([], 'id', 2, 2));
    }

    public function test_an_avatar_shows_a_picture_or_the_initials(): void
    {
        $this->pdo->exec("UPDATE articles SET title = 'éva <lee> stone' WHERE id = 1");
        $row = $this->query()->find('1', array_values((new ArticleResource())->getGrid()->getColumns()));
        $column = TextColumn::make('title');

        $this->assertInstanceOf(Article::class, $row);
        $this->assertStringContainsString('aria-hidden="true">ÉL</span>', $column->avatar()->html($row));
        $this->assertStringContainsString('&lt;lee&gt;', $column->html($row));
        $this->assertStringContainsString('src="/a.png?x=1&amp;y=2"', $column->avatar(fn(): string => '/a.png?x=1&y=2')->html($row));

        foreach (['javascript:alert(1)', '//other.example/a.png', ''] as $address) {
            $this->assertStringNotContainsString('<img', $column->avatar(fn(): string => $address)->html($row));
        }
    }

    public function test_a_badge_has_the_icon_of_its_color_or_its_own(): void
    {
        $column = BadgeColumn::make('status')->options(['on' => 'On', 'off' => 'Off'])->colors(['on' => 'success']);

        $this->assertSame(['success', 'draft'], [$column->iconOf('on'), $column->iconOf('off')]);
        $this->assertSame('lock', $column->icons(['off' => 'lock'])->iconOf('off'));

        $filter = $column->filterable()->filter();
        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame(['success', 'lock'], [$filter->iconOf('on'), $filter->iconOf('off')]);
    }

    public function test_columns_escape_their_values(): void
    {
        $this->pdo->exec("UPDATE articles SET title = '<b>x</b>' WHERE id = 1");
        $grid = (new ArticleResource())->getGrid();
        $row = $this->query()->find('1', array_values($grid->getColumns()));

        $this->assertInstanceOf(Article::class, $row);
        $this->assertSame('&lt;b&gt;x&lt;/b&gt;', $grid->getColumns()['title']->html($row));
        $this->assertStringContainsString('dk-badge--success">' . Icon::svg('success') . 'Active', $grid->getColumns()['status']->html($row));
        $this->assertStringContainsString('PHP</span><span class="dk-tag">News', $grid->getColumns()['labels.name']->html($row));
        $this->assertStringContainsString('Grace Hopper', $grid->getColumns()['author.name']->html($row));
        $this->assertStringContainsString('>2<', $grid->getColumns()['labels']->html($row));
    }

    public function test_options_are_counted_among_the_other_filters(): void
    {
        $counts = fn(string $filter, string $name, string $search = ''): array => array_column($this->query($filter)->choices($name, $search), 'count', 'value');

        $this->assertSame(['active' => 2, 'draft' => 1], $counts('', 'status'));
        $this->assertSame(['active' => 1, 'draft' => 1], $counts('status:active author:Ada', 'status'));
        $this->assertSame(['Ada' => 2, 'Grace Hopper' => 1], $counts('', 'author'));
        $this->assertSame(['Grace Hopper' => 1], $counts('', 'author', 'gra'));
        $this->assertSame(['PHP' => 2, 'News' => 1, 'Unused' => 0], $counts('', 'labels'));
        $this->assertSame(['PHP' => 1, 'News' => 0, 'Unused' => 0], $counts('status:draft', 'labels'));
    }

    public function test_it_edits_one_value(): void
    {
        $grid = $this->component();
        $grid->edit('=1', 'title', '=New%20title');
        $grid->edit('=1', 'status', '=0');
        $grid->edit('=2', 'title', '=ab');
        $grid->edit('=2', 'views', '=1');

        $this->assertSame(['New title', '0'], $this->values('SELECT title, status FROM articles WHERE id = 1'));
        $this->assertSame(['Second look', '500'], $this->values('SELECT title, views FROM articles WHERE id = 2'));
    }

    public function test_an_action_runs_on_the_selection_only(): void
    {
        $this->component()->run('publish', '=2,4');

        $this->assertSame([1, 2, 3, 4], $this->ids('status:active'));

        $this->component(['filter' => 'title:first'])->run('delete', '=*');

        $this->assertSame([2, 3, 4], $this->ids(''));
    }

    public function test_an_action_refuses_too_many_rows_and_broken_filters(): void
    {
        $this->component()->run('delete', '=*');
        $this->component(['filter' => 'statu:active'])->run('delete', '=*');

        $this->assertSame([1, 2, 3, 4], $this->ids(''));
    }

    public function test_a_failed_action_leaves_the_row_as_it_was(): void
    {
        $this->component()->run('break', '=1,2');

        $this->assertSame(['First steps'], $this->values('SELECT title FROM articles WHERE id = 1'));
        $this->assertFalse($this->pdo->inTransaction());
    }

    public function test_the_grid_works_without_the_table_of_the_views(): void
    {
        $this->pdo->exec('DROP TABLE desk_views');
        $store = new ViewStore();

        $this->assertSame([], $store->all('7', 'articles'));
        $this->assertFalse($store->isReady());

        $grid = $this->component(['filter' => 'views:>40']);
        $grid->saveView('=Popular');

        $this->assertSame('', $grid->view);
    }

    public function test_it_changes_the_number_of_rows_on_a_page(): void
    {
        $grid = $this->component(['page' => 3]);
        $grid->resize('=50');

        $this->assertSame([50, 1], [$grid->perPage, $grid->page]);
    }

    public function test_abilities_decide_per_row(): void
    {
        $this->guard->define('articles.delete', static fn(object $user, ?Article $article = null): bool => $article?->id === 2);
        $this->component()->run('delete', '=1,2');

        $this->assertSame([1, 3, 4], $this->ids(''));
    }

    public function test_nobody_gets_in_without_the_ability(): void
    {
        $this->guard->define('viewDesk', static fn(object $user): bool => false);

        $this->expectException(HttpException::class);
        $this->component();
    }

    public function test_the_access_is_checked_before_every_update(): void
    {
        $grid = $this->component();
        $this->guard->define('articles.view', static fn(object $user): bool => false);

        $this->expectException(HttpException::class);
        $grid->hydrate(['page' => 2]);
    }

    public function test_views_belong_to_one_person(): void
    {
        $grid = $this->component(['filter' => 'views:>40']);
        $grid->saveView('=Popular');
        $store = new ViewStore();

        $this->assertSame('my-1', $grid->view);
        $this->assertSame('views:>40', $store->all('7', 'articles')['my-1']->getFilter());
        $this->assertSame([], $store->all('8', 'articles'));

        $store->delete('8', 'articles', 1);
        $this->assertCount(1, $store->all('7', 'articles'));

        $grid->deleteView('my-1');
        $this->assertSame([], $store->all('7', 'articles'));
        $this->assertSame('', $grid->filter);
    }

    public function test_only_sortable_columns_are_sorted(): void
    {
        $grid = $this->component();
        $grid->sortBy('labels.name');
        $this->assertSame('', $grid->sort);

        $grid->sortBy('title');
        $grid->sortBy('title');
        $this->assertSame('-title', $grid->sort);

        $grid->sortTo('=views');
        $this->assertSame('views', $grid->sort);
        $grid->sortTo('=-views');
        $this->assertSame('-views', $grid->sort);

        foreach (['=labels.name', '=--views', '=unknown'] as $wrong) {
            $grid->sortTo($wrong);
            $this->assertSame('-views', $grid->sort);
        }

        $grid->sortTo('=');
        $this->assertSame('', $grid->sort);
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: list<int|null>}>
     */
    public static function pages(): array
    {
        return [
            'one page' => [1, 1, [1]],
            'few pages' => [2, 4, [1, 2, 3, 4]],
            'the start' => [1, 40, [1, 2, 3, 4, 5, null, 40]],
            'a gap of one page' => [3, 7, [1, 2, 3, 4, 5, 6, 7]],
            'the middle' => [20, 40, [1, null, 19, 20, 21, null, 40]],
            'the end' => [40, 40, [1, null, 36, 37, 38, 39, 40]],
            'past the end' => [90, 40, [1, null, 36, 37, 38, 39, 40]],
        ];
    }

    /**
     * @param list<int|null> $expected
     */
    #[DataProvider('pages')]
    public function test_it_lists_the_pages(int $page, int $pages, array $expected): void
    {
        $steps = new \ReflectionMethod(GridComponent::class, 'steps');

        $this->assertSame($expected, $steps->invoke(new GridComponent(), $page, $pages));
    }

    /**
     * @param array<string, mixed> $state
     */
    private function component(array $state = []): GridComponent
    {
        $component = new GridComponent();
        $component->hydrate(['resource' => 'articles', ...$state], allowLocked: true);
        $component->mount();

        return $component;
    }

    /**
     * @return list<string>
     */
    private function values(string $sql): array
    {
        $statement = $this->pdo->query($sql);
        $this->assertNotFalse($statement);

        return array_map(strval(...), (array) $statement->fetch(\PDO::FETCH_NUM));
    }
}
