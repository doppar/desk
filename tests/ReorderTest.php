<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Grid\Sequence;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\LabelResource;
use Doppar\Desk\Tests\Support\RankedResource;

final class ReorderTest extends TestCase
{
    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        RankedResource::$within = [];
        RankedResource::$related = [];
        AuthorResource::$related = [];
        $this->pdo->exec('DELETE FROM articles');

        foreach (['A' => 1, 'B' => 1, 'C' => 2, 'D' => 2, 'E' => 2, 'F' => null] as $name => $author) {
            $id = ord($name) - 64;
            $this->pdo->exec("INSERT INTO articles (id, title, status, views, author_id) VALUES ({$id}, 'Row {$name}', 1, {$id}, " . ($author ?? 'NULL') . ')');
        }

        if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $this->pdo->exec("SELECT setval('articles_id_seq', 6)");
        }

        $this->desk = $this->container->get(DeskManager::class)
            ->resources([RankedResource::class, ArticleResource::class, AuthorResource::class, LabelResource::class]);
    }

    protected function tearDown(): void
    {
        RankedResource::$within = [];
        RankedResource::$related = [];
        AuthorResource::$related = [];

        parent::tearDown();
    }

    public function test_the_rows_show_in_their_order(): void
    {
        $this->pdo->exec('UPDATE articles SET views = 7 - id');

        $this->assertSame('F E D C B A', $this->order());
    }

    public function test_a_row_takes_the_place_of_another_one(): void
    {
        $this->component()->move('5', '2');
        $this->assertSame('A E B C D F', $this->order());

        $this->component()->move('1', '4');
        $this->assertSame('E B C D A F', $this->order());

        $this->component()->move('6', '5');
        $this->assertSame('F E B C D A', $this->order());

        $this->component()->move('6', '1');
        $this->assertSame('E B C D A F', $this->order());
        $this->assertSame([1, 2, 3, 4, 5, 6], $this->places());
    }

    public function test_only_the_rows_in_between_change(): void
    {
        $this->pdo->exec('UPDATE articles SET views = id * 10');
        $this->component()->move('4', '2');

        $this->assertSame([10, 20, 21, 31, 50, 60], $this->places());
        $this->assertSame('A D B C E F', $this->order());
    }

    public function test_rows_without_a_place_of_their_own_are_numbered_first(): void
    {
        foreach (['0', 'NULL', 'CASE WHEN id < 4 THEN 1 ELSE NULL END'] as $value) {
            $this->pdo->exec("UPDATE articles SET views = {$value}");
            $before = explode(' ', $this->order());
            $moved = array_pop($before);
            $this->component()->move((string) $this->idOf($moved), (string) $this->idOf($before[0]));

            $this->assertSame(implode(' ', [$moved, ...$before]), $this->order(), $value);
            $this->assertSame([1, 2, 3, 4, 5, 6], $this->places(), $value);
        }
    }

    public function test_a_move_can_be_taken_back(): void
    {
        foreach ([['5', '2'], ['1', '4'], ['6', '1'], ['1', '6'], ['2', '3'], ['3', '2']] as [$key, $target]) {
            $before = $this->order();
            $back = $this->sequence()->move((int) $key, (int) $target, [], fn(int $place) => $this->sequence()->put((int) $key, $place, []));
            $this->assertNotSame($before, $this->order());

            $this->component()->move($key, (string) $back);
            $this->assertSame($before, $this->order(), "{$key} to {$target}");
        }
    }

    public function test_rows_that_do_not_show_keep_their_place(): void
    {
        $grid = $this->component();
        $grid->filter = 'title:"Row A" OR title:"Row F"';
        $grid->place('6', 'first');

        $this->assertSame('F A B C D E', $this->order());
    }

    public function test_a_row_goes_to_the_top_the_bottom_or_a_position(): void
    {
        $this->component()->place('5', 'first');
        $this->assertSame('E A B C D F', $this->order());

        $this->component()->place('5', 'last');
        $this->assertSame('A B C D F E', $this->order());

        $this->component()->place('1', '=3');
        $this->assertSame('B C A D F E', $this->order());

        $this->component()->place('5', '2');
        $this->assertSame('B E C A D F', $this->order());

        $this->component()->place('2', '99');
        $this->assertSame('E C A D F B', $this->order());
    }

    public function test_a_step_goes_to_the_next_page(): void
    {
        $grid = $this->component();
        $grid->nudge('3', '1');
        $this->assertSame(['A B D C E F', 2], [$this->order(), $grid->page]);

        $grid->nudge('3', '-1');
        $this->assertSame(['A B C D E F', 1], [$this->order(), $grid->page]);

        $grid->nudge('1', '-1');
        $this->assertSame(['A B C D E F', 1], [$this->order(), $grid->page]);
    }

    public function test_every_group_has_its_own_order(): void
    {
        RankedResource::$within = 'author_id';
        $this->pdo->exec('UPDATE articles SET views = 1');
        $grid = $this->component();
        $grid->move('5', '3');
        $this->assertSame([3 => 2, 4 => 3, 5 => 1], $this->placesOf(2));
        $this->assertSame([1 => 1, 2 => 1], $this->placesOf(1));

        $grid->move('5', '1');
        $this->assertSame([3 => 2, 4 => 3, 5 => 1], $this->placesOf(2));

        $grid->place('4', 'first');
        $this->assertSame([3 => 3, 4 => 1, 5 => 2], $this->placesOf(2));

        $grid->place('6', 'last');
        $this->assertSame(1, (int) $this->article(6)->views);
    }

    public function test_a_new_row_goes_to_the_end(): void
    {
        $this->write(null, ['title' => 'Row G', 'status' => '0']);
        $this->assertSame('A B C D E F G', $this->order());

        RankedResource::$within = 'author_id';
        $this->write(null, ['title' => 'Row H', 'status' => '0', 'author' => ['1']]);
        $this->assertSame(3, (int) $this->article(8)->views);
    }

    public function test_a_place_that_somebody_fills_in_is_kept(): void
    {
        $this->write(null, ['title' => 'Row G', 'status' => '1', 'views' => '2']);

        $this->assertSame(2, (int) $this->article(7)->views);
    }

    public function test_a_row_that_goes_to_another_group_goes_to_its_end(): void
    {
        RankedResource::$within = 'author_id';
        $this->write(3, ['author' => ['1']]);
        $this->assertSame(3, (int) $this->article(3)->views);

        $this->write(3, ['title' => 'Row 3']);
        $this->assertSame(3, (int) $this->article(3)->views);

        $this->component()->edit('4', 'author_id', '1');
        $this->assertSame(4, (int) $this->article(4)->views);
    }

    public function test_only_those_who_may_change_a_row_can_move_it(): void
    {
        $this->guard->define('ranked.update', static fn(object $user, ?Article $article = null): bool => $article === null || $article->id === 2);
        $this->component()->move('5', '1');
        $this->component()->place('5', 'first');
        $this->component()->nudge('3', '-1');
        $this->assertSame('A B C D E F', $this->order());

        $this->component()->move('2', '1');
        $this->assertSame('B A C D E F', $this->order());
    }

    public function test_a_grid_without_an_order_moves_nothing(): void
    {
        $grid = new GridComponent();
        $grid->hydrate(['resource' => 'articles'], allowLocked: true);
        $grid->mount();
        $grid->move('5', '1');
        $grid->place('5', 'first');
        $grid->nudge('5', '-1');

        $this->assertSame([1, 2, 3, 4, 5, 6], $this->places());
    }

    public function test_a_row_that_is_gone_changes_nothing(): void
    {
        $this->component()->move('5', '99');
        $this->component()->move('99', '1');
        $this->component()->move('5', '5');

        $this->assertSame('A B C D E F', $this->order());
    }

    public function test_the_history_keeps_the_move(): void
    {
        $this->component()->move('5', '2');

        $this->assertSame([['updated', 'Move', ['views' => ['from' => '5', 'to' => '2']]]], $this->changesOf('ranked', 5));
        $this->assertSame([], $this->changesOf('ranked', 2));
    }

    public function test_the_rows_of_a_relation_have_an_order_for_each_parent(): void
    {
        AuthorResource::$related = [RelatedGrid::make('articles')->resource(ArticleResource::class)->reorderable('views')];
        $this->pdo->exec('UPDATE articles SET views = 1');
        $grid = $this->component('authors:2:articles');
        $grid->move('5', '3');

        $this->assertSame([3 => 2, 4 => 3, 5 => 1], $this->placesOf(2));
        $this->assertSame([1 => 1, 2 => 1], $this->placesOf(1));

        $resource = $this->desk->find('authors:2:articles');
        (new FormWriter($resource->getForm(), resource: $resource))->save($resource->newRecord(), ['title' => 'Row G', 'status' => '0']);
        $this->assertSame(4, (int) $this->article(7)->views);
    }

    public function test_the_table_between_keeps_the_order_of_linked_rows(): void
    {
        $this->pdo->exec('ALTER TABLE article_label ADD place INTEGER');
        $this->pdo->exec('DELETE FROM article_label');
        $this->pdo->exec('INSERT INTO article_label (article_id, label_id) VALUES (1, 1), (1, 2), (2, 1), (2, 3)');
        RankedResource::$related = [RelatedGrid::make('labels')->resource(LabelResource::class)->reorderable('place')->copied()];
        $grid = $this->component('ranked:1:labels');
        $labels = fn(int $article): array => array_map(intval(...), $this->pdo->query("SELECT label_id FROM article_label WHERE article_id = {$article} ORDER BY place, label_id")->fetchAll(\PDO::FETCH_COLUMN));
        $shown = fn(): array => array_map(fn(object $row): int => (int) $row->id, (new GridQuery($resource = $this->desk->find('ranked:1:labels'), $resource->getGrid()))->page([], 'place', 1, 10));

        $grid->move('2', '1');
        $this->assertSame([[2, 1], [2, 1], [1, 3]], [$labels(1), $shown(), $labels(2)]);

        $this->desk->find('ranked:1:labels')->attach(['3'], 10);
        $this->assertSame([2, 1, 3], $labels(1));

        $grid->place('3', 'first');
        $this->assertSame([3, 2, 1], $shown());

        $this->pdo->exec('DELETE FROM article_label WHERE article_id = 1 AND label_id = 2');
        $this->write(1, ['labels' => ['1', '2', '3']]);
        $this->assertSame([3, 1, 2], $labels(1));

        $this->desk->find('ranked:1:labels')->copyTo($this->desk->find('ranked:4:labels'), static fn(object $row): object => $row, static fn(): null => null);
        $this->assertSame([3, 1, 2], $labels(4));

        $this->guard->define('ranked.update', static fn(object $user): bool => false);
        $this->component('ranked:1:labels')->move('2', '3');
        $this->assertSame([3, 1, 2], $labels(1));
    }

    public function test_linked_rows_do_not_take_the_order_of_their_own_page(): void
    {
        RankedResource::$related = [RelatedGrid::make('labels')->resource(LabelResource::class)];

        $this->assertNull($this->desk->find('ranked:1:labels')->getGrid()->getOrder());
    }

    public function test_many_rows_are_numbered_in_parts(): void
    {
        $values = implode(', ', array_map(static fn(int $id): string => "({$id}, 'Many', 0)", range(101, 1300)));
        $this->pdo->exec("INSERT INTO articles (id, title, views) VALUES {$values}");
        $this->pdo->exec('UPDATE articles SET views = 0');
        $this->component()->move('1300', '1');

        $this->assertSame(range(1, 1206), $this->places());
        $this->assertSame(1, (int) $this->article(1300)->views);
        $this->assertSame(1206, (int) $this->article(1299)->views);
    }

    private function component(string $resource = 'ranked'): GridComponent
    {
        $grid = new GridComponent();
        $grid->hydrate(['resource' => $resource], allowLocked: true);
        $grid->mount();

        return $grid;
    }

    private function sequence(): Sequence
    {
        return $this->desk->find('ranked')->ownSequence() ?? throw new \LogicException('No order.');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function write(?int $key, array $values): void
    {
        $resource = $this->desk->find('ranked');
        (new FormWriter($resource->getForm(), resource: $resource))->save($key === null ? $resource->newRecord() : $this->article($key), $values);
    }

    private function order(): string
    {
        $resource = $this->desk->find('ranked');
        $rows = (new GridQuery($resource, $resource->getGrid()))->page([], 'views', 1, 100);

        return implode(' ', array_map(static fn(object $row): string => substr($row->title, 4), $rows));
    }

    private function idOf(string $name): int
    {
        return ord($name) - 64;
    }

    /**
     * @return list<int>
     */
    private function places(): array
    {
        return array_map(intval(...), $this->pdo->query('SELECT views FROM articles ORDER BY views')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @return array<int, int>
     */
    private function placesOf(int $author): array
    {
        return array_map(intval(...), $this->pdo->query("SELECT id, views FROM articles WHERE author_id = {$author} ORDER BY id")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    private function article(int $key): Article
    {
        return (new Article())->newQuery()->where('id', $key)->first();
    }
}
