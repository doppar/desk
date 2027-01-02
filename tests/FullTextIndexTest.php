<?php

namespace Doppar\Desk\Tests;

use Doppar\Compass\CompassManager;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Tests\Support\FoundArticle;
use Doppar\Desk\Tests\Support\FoundResource;
use PDO;
use Phaseolies\Database\Entity\Builder;

final class FullTextIndexTest extends TestCase
{
    protected function settings(): array
    {
        return ['compass' => ['driver' => 'database', 'drivers' => ['database' => ['language' => 'english']]], 'desk' => ['media' => false]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        FoundResource::$change = null;
        FoundResource::$limit = null;
        $this->container->instance(CompassManager::class, new CompassManager());
        app(DeskManager::class)->resources([FoundResource::class]);
        $this->pdo->exec("UPDATE articles SET title = 'Camping stove and camping gas' WHERE id = 1");
        $this->pdo->exec("UPDATE articles SET title = 'Stove' WHERE id = 2");
        $this->pdo->exec("UPDATE articles SET title = 'Camping chair with a long name for camping' WHERE id = 3");
        $this->pdo->exec("UPDATE articles SET title = 'Lamp' WHERE id = 4");
    }

    private function search(string $filter): GridQuery
    {
        $resource = new FoundResource();

        return new GridQuery($resource, $resource->getGrid(), $filter);
    }

    /**
     * @return list<int>
     */
    private function found(string $filter, string $sort = ''): array
    {
        $query = $this->search($filter);

        return array_map(intval(...), $query->keys($query->order($sort)));
    }

    public function test_it_searches_the_index_of_the_database(): void
    {
        app(CompassManager::class)->prepare(FoundArticle::class);

        $this->assertSame([1, 3], $this->found('camping', 'id'));
        $this->assertSame([1], $this->found('stove camping'));
        $this->assertSame([3], $this->found('camp -stove'));
        $this->assertSame([4, 2], $this->found('-camping', '-id'));
        $this->assertSame([1, 2, 4], $this->found('stove OR lamp', 'id'));
        $this->assertSame([1, 3], $this->found('camping status:active', 'id'));
        $this->assertSame([], $this->found('tent'));
        $this->assertSame([], $this->found('"---"'));
        $this->assertSame(2, $this->search('camping')->rows()->count());
        $this->assertNull($this->search('camping')->note());
        $this->assertSame(GridQuery::CLOSEST, $this->search('camping')->order());
        $this->assertEqualsCanonicalizing([1, 3], $this->found('camping'));
        $this->assertCount(1, $this->search('camping')->page([], GridQuery::CLOSEST, 2, 1));
    }

    public function test_every_row_counts_and_not_only_the_best(): void
    {
        app(CompassManager::class)->prepare(FoundArticle::class);
        $add = $this->pdo->prepare('INSERT INTO articles (title, status, author_id) VALUES (?, 1, ?)');

        for ($row = 0; $row < 1200; $row++) {
            $add->execute(["Tent {$row}", $row % 2 + 1]);
        }

        FoundResource::$limit = static fn(Builder $query): Builder => $query->where('author_id', 1);
        $this->assertSame(600, $this->search('tent')->rows()->count());
        $this->assertCount(600, array_unique($this->found('tent')));
        $this->assertNull($this->search('tent')->note());
    }

    public function test_the_columns_are_searched_until_the_index_is_there(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            $this->markTestSkipped('Only MySQL cannot search without an index.');
        }

        $this->assertSame([1], $this->found('stove camping'));
    }
}
