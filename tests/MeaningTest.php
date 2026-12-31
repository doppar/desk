<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Ask\Briefing;
use Doppar\Desk\Console\LearnCommand;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Meaning\Ledger;
use Doppar\Desk\Meaning\Meaning;
use Doppar\Desk\Meaning\Subject;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\MeantResource;
use Doppar\Desk\Tests\Support\SimpleEngine;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Symfony\Component\Console\Tester\CommandTester;

final class MeaningTest extends TestCase
{
    private SimpleEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        MeantResource::$columns = ['title', 'author.name', 'labels.name'];
        MeantResource::$name = 'about';
        MeantResource::$from = null;
        $this->engine = new SimpleEngine();
        $this->start();
        app(DeskManager::class)->resources([MeantResource::class]);
        $this->pdo->exec("UPDATE articles SET title = 'Red toy car' WHERE id = 1");
        $this->pdo->exec("UPDATE articles SET title = 'Headphones, a kid can listen to a song' WHERE id = 2");
        $this->pdo->exec("UPDATE articles SET title = 'Steel knife' WHERE id = 3");
        $this->pdo->exec("UPDATE articles SET title = 'Tax form' WHERE id = 4");
    }

    protected function tearDown(): void
    {
        unset(HookHandler::$hooks[Article::class]);
        parent::tearDown();
    }

    private function start(): void
    {
        $this->container->instance(Meaning::class, new Meaning($this->engine, new Ledger()));
    }

    /**
     * @param list<string> $resources
     */
    private function learn(array $resources = []): CommandTester
    {
        $tester = new CommandTester(new LearnCommand());
        $tester->execute(['resources' => $resources]);

        return $tester;
    }

    private function meant(string $filter): GridQuery
    {
        $resource = new MeantResource();

        return new GridQuery($resource, $resource->getGrid(), $filter);
    }

    /**
     * @return list<int>
     */
    private function found(string $filter, string $sort = ''): array
    {
        $query = $this->meant($filter);
        $this->assertSame([], $query->filter()->problems);

        return array_map(intval(...), $query->keys($query->order($sort)));
    }

    public function test_rows_are_found_by_what_they_are_about(): void
    {
        $this->learn();

        $this->assertSame([1], $this->found('about:"gift for a child"'));
        $this->assertSame([2], $this->found('about:music'));
        $this->assertSame([3], $this->found('about:cook'));
        $this->assertSame([], $this->found('about:weather'));
        $this->assertSame([], $this->found('about:""'));
    }

    public function test_the_closest_come_first_unless_somebody_sorts(): void
    {
        $this->learn();

        $this->assertSame([2, 1], $this->found('about:"a song for a kid"'));
        $this->assertSame([1, 2], $this->found('about:"a song for a kid"', 'id'));
        $this->assertSame([1, 2], $this->found('about:"a song for a kid"', 'views'));
        $this->assertSame([1], $this->found('about:"a song for a kid" status:active'));
        $this->assertSame([2], $this->found('about:"a song for a kid" -status:active'));
        $this->assertSame([4, 3], $this->found('-about:"a song for a kid"'));
        $this->assertSame([3, 2], $this->found('about:music OR about:cook'));
        $this->assertSame([2, 3], $this->found('about:music,cook'));
        $this->assertSame([2, 1], array_map(static fn($row): int => (int) $row->getKey(), $this->meant('about:"a song for a kid"')->page([], GridQuery::CLOSEST, 1, 10)));
        $this->assertSame(GridQuery::CLOSEST, $this->meant('about:music')->order());
        $this->assertSame(GridQuery::CLOSEST, $this->meant('about:music')->order(GridQuery::CLOSEST));
        $this->assertSame('', $this->meant('status:active')->order(GridQuery::CLOSEST));
    }

    public function test_it_reads_related_rows_and_leaves_html_out(): void
    {
        $this->pdo->exec("UPDATE articles SET title = '<p>Caf&eacute;</p><p>to   play</p>' WHERE id = 1");
        $this->learn();

        $this->assertContains('Café to play. Grace Hopper. PHP, News', $this->engine->read);
        $this->assertContains('Tax form', $this->engine->read);
    }

    public function test_rows_that_the_resource_hides_do_not_push_others_out(): void
    {
        $rows = implode(', ', array_map(static fn(int $id): string => "({$id}, 'toy', 1, 0, NULL, NULL)", range(100, 420)));
        $this->pdo->exec("INSERT INTO articles VALUES {$rows}, (500, 'toy music', 1, 0, NULL, NULL)");
        $this->learn();
        MeantResource::$from = 500;

        $this->assertSame([500], $this->found('about:toy'));
        $this->assertSame([200, 1000], $this->engine->looks);

        MeantResource::$from = null;
        $this->assertCount(Meaning::ROWS, $this->found('about:toy'));
    }

    public function test_the_filter_is_there_once_rows_were_learned(): void
    {
        $this->assertSame(['There is no filter "about". Put the text in quotes to search for it.'], $this->meant('about:toy')->filter()->problems);

        $this->learn();
        $this->start();
        $filters = (new MeantResource())->getGrid()->getFilters();
        $this->assertSame(['name' => 'about', 'label' => 'About', 'type' => 'meaning', 'pinned' => false], $filters['about']->toArray());
        $this->assertStringContainsString('- about (About): what a row is about', (new Briefing(new MeantResource()))->text());

        $this->engine->installed = false;
        $this->assertArrayNotHasKey('about', (new MeantResource())->getGrid()->getFilters());
    }

    public function test_the_filter_can_have_another_name(): void
    {
        MeantResource::$name = 'similar';
        $this->learn();

        $this->assertSame([1], $this->found('similar:child'));
        MeantResource::$name = 'title';
        $this->assertSame([3], $this->found('title:steel'));
    }

    public function test_a_row_is_learned_again_when_it_changes(): void
    {
        $this->learn();
        (new MeantResource())->getGrid();
        $this->engine->read = [];

        $article = Article::find(4);
        $article->views = 41;
        $article->save();
        $this->assertSame([], $this->engine->read);

        $article->title = 'A toy';
        $article->save();
        $this->assertSame(['A toy'], $this->engine->read);
        $this->assertContains(4, $this->found('about:child'));

        $new = new Article();
        $new->title = 'Song book';
        $new->save();
        $this->assertContains((int) $new->getKey(), $this->found('about:music'));

        $new->delete();
        $this->assertNotContains((int) $new->getKey(), $this->found('about:music'));
        $this->assertCount(4, array_merge(...array_values($this->engine->kept)));
    }

    public function test_many_changes_wait_and_are_caught_up(): void
    {
        $this->learn();
        (new MeantResource())->getGrid();
        $meaning = app(Meaning::class);
        $subject = new Subject(Article::class, MeantResource::$columns);
        $this->pdo->exec('INSERT INTO articles VALUES ' . implode(', ', array_map(static fn(int $id): string => "({$id}, 'toy', 1, 0, NULL, NULL)", range(100, 159))));
        (new \ReflectionProperty($meaning, 'changed'))->setValue($meaning, [$subject->key() => array_fill_keys(range(100, 159), true)]);
        $ledger = new Ledger();

        $meaning->catchUp();
        $this->assertCount(35, $ledger->waiting($subject, 100));
        $this->assertCount(29, $this->engine->kept[$subject->key()]);

        $article = Article::find(4);
        $article->title = 'Knife';
        $article->save();
        $this->assertCount(11, $ledger->waiting($subject, 100));

        $this->learn();
        $this->assertCount(0, $ledger->waiting($subject, 100));
        $this->assertCount(64, $this->engine->kept[$subject->key()]);
    }

    public function test_a_broken_model_stops_the_search_and_nothing_else(): void
    {
        $this->learn();
        (new MeantResource())->getGrid();
        $this->engine->broken = true;

        $article = Article::find(4);
        $article->title = 'A toy';
        $this->assertTrue($article->save());
        $this->assertSame(['4'], (new Ledger())->waiting(new Subject(Article::class, MeantResource::$columns), 10));
        $this->assertSame(['Searching by meaning does not work right now. Search for a word.'], $this->meant('about:toy')->filter()->problems);

        $this->engine->broken = false;
        $article = Article::find(3);
        $article->title = 'Spoon';
        $article->save();
        $this->assertEqualsCanonicalizing([4, 1], $this->found('about:toy'));
    }

    public function test_the_command_learns_what_is_new_and_forgets_the_rest(): void
    {
        $this->assertStringContainsString('4 of 4 rows were new or changed.', $this->learn()->getDisplay());
        $this->assertStringContainsString('0 of 4 rows were new or changed.', $this->learn(['meant'])->getDisplay());

        $this->pdo->exec('DELETE FROM articles WHERE id = 1');
        $this->pdo->exec("UPDATE articles SET title = 'Song' WHERE id = 4");
        $display = $this->learn()->getDisplay();
        $this->assertStringContainsString('1 of 3 rows were new or changed.', $display);
        $this->assertStringContainsString('1 row was forgotten.', $display);

        $this->engine->version = 'two';
        $this->assertStringContainsString('3 of 3 rows were new or changed.', $this->learn()->getDisplay());

        MeantResource::$columns = ['title'];
        $this->assertStringContainsString('3 rows were forgotten.', $this->learn()->getDisplay());
        $this->assertSame([3], array_values(array_unique(array_map(count(...), array_filter($this->engine->kept)))));
        $this->assertCount(1, array_filter($this->engine->kept));
    }

    public function test_the_command_says_what_is_missing(): void
    {
        $this->assertStringContainsString('called "books"', $this->learn(['books'])->getDisplay());

        $this->engine->installed = false;
        $this->assertStringContainsString('composer require doppar/embeds', $this->learn()->getDisplay());

        $this->engine->installed = true;
        $this->engine->missing = 'embeddings';
        $this->assertStringContainsString('The table "embeddings" is missing.', $this->learn()->getDisplay());
        $this->pdo->exec('DROP TABLE desk_meanings');
        $this->start();
        $tester = $this->learn();
        $this->assertStringContainsString('php pool migrate', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
        $this->assertSame([1, 2, 3, 4], $this->found('', 'id'));

        MeantResource::$columns = [];
        $this->assertStringContainsString('No grid has searchByMeaning() yet.', $this->learn()->getDisplay());
    }

    public function test_an_empty_text_is_not_searched(): void
    {
        MeantResource::$columns = ['title'];
        $this->pdo->exec("UPDATE articles SET title = '' WHERE id = 1");
        $this->learn();

        $this->assertCount(3, $this->engine->kept[(new Subject(Article::class, ['title']))->key()]);
        $this->assertStringContainsString('0 of 4 rows', $this->learn()->getDisplay());
    }

    public function test_loose_words_can_be_searched_by_meaning_instead(): void
    {
        $this->assertSame('', $this->meant('gift child')->words());
        $this->learn();
        $this->start();

        $this->assertSame('gift child', $this->meant('gift child status:active')->words());
        $this->assertSame('', $this->meant('status:active')->words());
        $this->assertSame('', $this->meant('-gift')->words());
    }
}
