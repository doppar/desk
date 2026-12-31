<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\History\ActivityResource;
use Doppar\Desk\History\Change;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\History\History;
use Doppar\Desk\History\TextDiff;
use Doppar\Desk\Http\HistoryController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\EntryPolicy;
use Doppar\Desk\Tests\Support\JournaledEntry;
use Doppar\Desk\Tests\Support\JournaledResource;
use Phaseolies\Config\Config;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;

final class HistoryTest extends TestCase
{
    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo->exec('ALTER TABLE articles ADD deleted_at TIMESTAMP NULL');
        $this->pdo->exec('ALTER TABLE articles ADD secret VARCHAR(255)');
        $this->pdo->exec('ALTER TABLE articles ADD body TEXT');
        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 7, 'name' => 'Sam Jones']);
        JournaledResource::$describe = null;
        $this->use(JournaledResource::class, AuthorResource::class);
    }

    public function test_a_form_writes_down_the_old_and_the_new_value(): void
    {
        $this->save(1, ['title' => 'New name', 'labels' => ['2', '3'], 'author' => ['1']]);

        $this->assertSame([['updated', '', [
            'title' => ['from' => 'First steps', 'to' => 'New name'],
            'author' => ['from' => ['2'], 'to' => ['1']],
            'labels' => ['from' => ['1', '2'], 'to' => ['2', '3']],
        ]]], $this->changesOf('entries', 1));

        $change = $this->last();
        $this->assertSame(['7', 'Sam Jones', 'New name'], [(string) $change->user_id, $change->user_name, $change->title]);
        $this->assertLessThan(60, abs(time() - (int) strtotime((string) $change->created_at)));
    }

    public function test_a_save_without_changes_leaves_no_trace(): void
    {
        $this->save(1, ['title' => 'First steps']);
        $this->save(1, ['title' => 'No'], 422);

        $this->assertSame([], $this->changesOf('entries', 1));
    }

    public function test_a_new_row_starts_its_history(): void
    {
        $response = $this->decode($this->records()->store($this->request(['values' => ['title' => 'Brand new', 'status' => '0']]), 'entries'));

        $this->assertSame([['created', '', []]], $this->changesOf('entries', $response['key']));
        $this->assertStringContainsString('created this journaled entry', $this->history((int) $response['key'])['html']);
    }

    public function test_the_grid_writes_down_what_changes(): void
    {
        $grid = $this->grid('entries');
        $grid->edit('1', 'title', '=' . 'Changed here');
        $grid->run('publish', '2');
        $grid->run('publish', '1');
        $grid->run('break', '1');

        $this->assertSame([['updated', '', ['title' => ['from' => 'First steps', 'to' => 'Changed here']]]], $this->changesOf('entries', 1));
        $this->assertSame([['updated', 'Publish', ['status' => ['from' => '0', 'to' => '1']]]], $this->changesOf('entries', 2));
    }

    public function test_deleting_and_restoring_are_written_down(): void
    {
        $this->grid('entries')->run('delete', '1,2');
        $this->grid('entries')->restore('1');
        $this->grid('entries:deleted')->run('force-delete', '2');

        $this->assertSame(['deleted', 'restored'], array_column($this->changesOf('entries', 1), 0));
        $this->assertSame(['deleted', 'erased'], array_column($this->changesOf('entries', 2), 0));
        $this->assertSame('Second look', $this->last()->title);
    }

    public function test_a_secret_is_never_kept(): void
    {
        $this->save(1, ['secret' => 'open sesame']);

        $this->assertSame([['updated', '', ['secret' => ['secret' => true]]]], $this->changesOf('entries', 1));
        $this->assertStringNotContainsString('sesame', (string) $this->last()->changes);
        $html = $this->history(1)['html'];
        $this->assertStringContainsString('The value is never shown.', $html);
        $this->assertStringNotContainsString('data-undo', $html);
        $this->assertSame(422, $this->undo(1, 'field', 'secret')[0]);
    }

    public function test_a_resource_decides_what_is_kept(): void
    {
        JournaledResource::$describe = static fn(History $history): History => $history->except(['title'])->also(['deleted_at' => 'Gone', 'author_id' => 'Writer number']);
        $this->use(JournaledResource::class);
        $this->save(1, ['title' => 'Quiet change']);
        $this->save(1, ['title' => 'Quiet again', 'author' => ['1']]);

        $this->assertSame([['updated', '', ['author' => ['from' => ['2'], 'to' => ['1']], 'author_id' => ['from' => '2', 'to' => '1']]]], $this->changesOf('entries', 1));

        JournaledResource::$describe = static fn(History $history): History => $history->enabled(false);
        $this->use(JournaledResource::class);
        $this->save(1, ['title' => 'Unseen']);
        $this->assertCount(1, $this->changesOf('entries', 1));
        $this->assertArrayNotHasKey('history', $this->desk->find('entries')->abilities());
        $this->assertSame(403, $this->statusOf(fn() => $this->history(1)));
    }

    public function test_the_panel_works_without_the_table_and_without_history(): void
    {
        Config::set('desk.history.enabled', false);
        $this->use(JournaledResource::class);
        $this->save(1, ['title' => 'Not kept']);
        $this->assertSame([], $this->changesOf('entries', 1));
        $this->assertArrayNotHasKey('activity', $this->desk->all());
        $this->assertArrayNotHasKey('history', $this->desk->find('entries')->abilities());

        Config::set('desk.history.enabled', true);
        $this->pdo->exec('DROP TABLE desk_changes');
        $this->container->instance(ChangeLog::class, new ChangeLog());
        $this->use(JournaledResource::class);
        $this->save(1, ['title' => 'Still saved']);
        $this->assertSame('Still saved', $this->entry(1)->title);
        $this->assertArrayNotHasKey('activity', $this->desk->visible());
        $this->assertSame(403, $this->statusOf(fn() => $this->history(1)));
    }

    public function test_a_change_that_fails_is_not_in_the_history(): void
    {
        $this->grid('entries')->run('break', '1');

        $this->assertSame('First steps', $this->entry(1)->title);
        $this->assertSame([], $this->changesOf('entries', 1));
    }

    public function test_the_history_shows_values_the_way_people_know_them(): void
    {
        $this->save(1, ['status' => '0', 'labels' => ['2', '3'], 'author' => ['1'], 'title' => '<b>Bold</b>']);
        $html = $this->history(1)['html'];

        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt;', $html);
        $this->assertMatchesRegularExpression('#Active</span>.*Draft</span>#s', $html);
        $this->assertMatchesRegularExpression('#Grace Hopper</span>.*Ada</span>#s', $html);
        $this->assertStringContainsString('</i>PHP</span>', $html);
        $this->assertStringContainsString('</i>Unused</span>', $html);
        $this->assertStringNotContainsString('</i>News</span>', $html);
        $this->assertStringContainsString('<b>Sam Jones</b> changed this journaled entry', $html);
    }

    public function test_the_history_comes_in_parts(): void
    {
        foreach (range(1, 23) as $number) {
            $this->save(1, ['title' => "Name {$number}"]);
        }

        $first = $this->history(1);
        $second = $this->history(1, $first['next']);

        $this->assertSame([20, 3], [substr_count($first['html'], '<li '), substr_count($second['html'], '<li ')]);
        $this->assertNull($second['next']);
        $this->assertStringContainsString('Name 23', $first['html']);
        $this->assertStringContainsString('First steps', $second['html']);
    }

    public function test_one_field_goes_back(): void
    {
        $this->save(1, ['title' => 'New name', 'author' => ['1']]);
        [$status, $data] = $this->undo(1, 'field', 'title');

        $this->assertSame([200, 'Title put back.'], [$status, $data['message']]);
        $this->assertSame(['First steps', 1], [$this->entry(1)->title, (int) $this->entry(1)->author_id]);
        $this->assertSame(['updated', 'Undo', ['title' => ['from' => 'New name', 'to' => 'First steps']]], $this->changesOf('entries', 1)[1]);
    }

    public function test_a_whole_change_goes_back(): void
    {
        $this->save(1, ['title' => 'New name', 'author' => ['1'], 'labels' => ['3'], 'status' => '0']);
        [$status, $data] = $this->undo(1, 'change');

        $this->assertSame([200, 'Title, Status, Author and Labels put back.'], [$status, $data['message']]);
        $entry = $this->entry(1);
        $this->assertSame(['First steps', 1, 2, 10], [$entry->title, (int) $entry->status, (int) $entry->author_id, (int) $entry->views]);
        $this->assertSame([1, 2], array_map(intval(...), $this->pdo->query('SELECT label_id FROM article_label WHERE article_id = 1 ORDER BY label_id')->fetchAll(\PDO::FETCH_COLUMN)));
        $this->assertSame(422, $this->undo(1, 'change', id: $this->ids('entries')[0])[0]);
    }

    public function test_an_undo_can_be_undone(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->undo(1, 'change');
        $this->undo(1, 'change');

        $this->assertSame('New name', $this->entry(1)->title);
    }

    public function test_a_row_goes_back_to_an_earlier_version(): void
    {
        $this->save(1, ['title' => 'Second name']);
        $this->save(1, ['title' => 'Third name', 'author' => ['1']]);
        $this->save(1, ['views' => '99']);
        $changes = $this->ids('entries');

        $this->assertSame(200, $this->undo(1, 'row', id: $changes[1])[0]);
        $entry = $this->entry(1);
        $this->assertSame(['Second name', 2, 10], [$entry->title, (int) $entry->author_id, (int) $entry->views]);
    }

    public function test_a_value_that_changed_again_is_not_lost_silently(): void
    {
        $this->save(1, ['title' => 'Second name']);
        $first = $this->ids('entries')[0];
        $this->save(1, ['title' => 'Third name']);

        [$status, $data] = $this->undo(1, 'field', 'title', $first);
        $this->assertSame([409, 'Title changed again after this. Undo it anyway?'], [$status, $data['message']]);
        $this->assertSame('Third name', $this->entry(1)->title);

        $this->assertSame(200, $this->undo(1, 'field', 'title', $first, true)[0]);
        $this->assertSame('First steps', $this->entry(1)->title);
    }

    public function test_an_undo_follows_the_rules_of_the_form(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->pdo->exec("UPDATE articles SET title = 'First steps' WHERE id = 3");
        [$status, $data] = $this->undo(1, 'change');

        $this->assertSame([422, 'Title: This is already in use.'], [$status, $data['message']]);
        $this->assertSame('New name', $this->entry(1)->title);
    }

    public function test_a_related_row_that_is_gone_stays_gone(): void
    {
        $this->save(1, ['labels' => ['3'], 'author' => ['1']]);
        $this->pdo->exec('DELETE FROM labels WHERE id = 1');
        $this->pdo->exec('DELETE FROM authors WHERE id = 2');

        $html = $this->history(1)['html'];
        $this->assertStringContainsString('1 (deleted)', $html);
        [$status, $data] = $this->undo(1, 'change');
        $this->assertSame([200, 'Author and Labels could not be put back completely.'], [$status, $data['message']]);
        $this->assertSame(1, (int) $this->entry(1)->author_id);

        $this->assertSame(422, $this->undo(1, 'field', 'author', $this->ids('entries')[0], true)[0]);
    }

    public function test_a_column_of_the_grid_goes_back_without_a_form(): void
    {
        $resource = new class extends JournaledResource {
            public function form(\Doppar\Desk\Form\Form $form): \Doppar\Desk\Form\Form
            {
                return $form;
            }
        };
        $this->use($resource::class);
        $this->grid('entries')->edit('1', 'title', '=New name');
        $this->grid('entries')->edit('1', 'status', '=0');

        $this->assertSame(200, $this->undo(1, 'row', id: $this->ids('entries')[0])[0]);
        $this->assertSame(['First steps', 1], [$this->entry(1)->title, (int) $this->entry(1)->status]);

        $this->grid('entries')->edit('1', 'title', '=New name');
        $this->pdo->exec("UPDATE desk_changes SET changes = '{\"title\":{\"from\":\"No\",\"to\":\"New name\"}}'");
        $this->assertSame(422, $this->undo(1, 'change')[0]);
        $this->assertSame('New name', $this->entry(1)->title);
    }

    public function test_the_buttons_show_only_what_can_be_undone(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->assertStringContainsString('data-undo="field" data-field="title"', $this->history(1)['html']);

        $this->save(1, ['title' => 'First steps']);
        $html = $this->history(1)['html'];
        $this->assertSame(1, substr_count($html, 'data-undo="field"'));
        $this->assertSame(1, substr_count($html, 'data-undo="row"'));

        JournaledResource::$describe = static fn(History $history): History => $history->undoable(false);
        $this->use(JournaledResource::class);
        $this->assertStringNotContainsString('data-undo', $this->history(1)['html']);
        $this->assertSame(403, $this->statusOf(fn() => $this->undo(1, 'change')));
        $this->assertSame(['history'], array_values(array_intersect(['history', 'undo'], array_keys($this->desk->find('entries')->abilities()))));
    }

    public function test_abilities_decide_who_may_see_and_undo(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->save(2, ['title' => 'Another name']);

        $this->guard->define('entries.undo', static fn(): bool => false);
        $this->assertStringNotContainsString('data-undo', $this->history(1)['html']);
        $this->assertSame(403, $this->statusOf(fn() => $this->undo(1, 'change')));

        $this->guard->define('entries.history', static fn(object $user, JournaledEntry $entry): bool => (int) $entry->id === 1);
        $this->assertNotSame('', $this->history(1)['html']);
        $this->assertSame(403, $this->statusOf(fn() => $this->history(2)));
        $this->assertSame(404, $this->statusOf(fn() => $this->history(99)));
    }

    public function test_who_may_not_change_a_row_sees_only_what_the_grid_shows(): void
    {
        $this->save(2, ['title' => 'Another name', 'body' => 'Only in the form', 'secret' => 'hush hush']);
        $this->guard->authorize(JournaledEntry::class, EntryPolicy::class);

        $html = $this->history(2)['html'];
        $this->assertStringContainsString('Another name', $html);
        $this->assertStringNotContainsString('Only in the form', $html);
        $this->assertStringNotContainsString('Secret', $html);
        $this->assertStringNotContainsString('data-undo', $html);
        $this->assertSame(403, $this->statusOf(fn() => $this->undo(2, 'change')));
    }

    public function test_a_change_of_another_row_cannot_be_reached(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->save(2, ['title' => 'Another name']);

        $this->assertSame(404, $this->statusOf(fn() => $this->undo(1, 'change', id: $this->ids('entries')[1])));
        $this->assertSame(404, $this->statusOf(fn() => $this->undo(1, 'everything')));
        $this->assertSame(422, $this->undo(1, 'field', 'views', $this->ids('entries')[0])[0]);
    }

    public function test_a_deleted_row_shows_its_history_and_offers_no_undo(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->grid('entries')->run('delete', '1');
        $page = $this->decode($this->controller()->show($this->request(), 'entries:deleted', '1'));

        $this->assertStringContainsString('deleted this journaled entry', $page['html']);
        $this->assertStringContainsString('New name', $page['html']);
        $this->assertStringNotContainsString('data-undo', $page['html']);
        $this->assertSame(403, $this->statusOf(fn() => $this->controller()->undo($this->request(['change' => $this->ids('entries')[0], 'scope' => 'change']), 'entries:deleted', '1')));
    }

    public function test_the_activity_page_shows_every_change(): void
    {
        $this->save(1, ['title' => 'New name']);
        $this->grid('entries')->run('delete', '2');
        $this->records()->update($this->request(['values' => ['name' => 'Ada L.']]), 'authors', '1');

        $rows = $this->activity();
        $this->assertSame(['Ada L.', 'Second look', 'New name'], array_column($rows, 'title'));
        $this->assertSame(['Name', '', 'Title'], array_column($rows, 'changes'));
        $this->assertSame(['Authors', 'Journaled entries', 'Journaled entries'], array_column($rows, 'resource'));
        $this->assertSame(['Changed', 'Deleted', 'Changed'], array_column($rows, 'event'));
        $this->assertCount(1, $this->activity('what:deleted'));
        $this->assertCount(1, $this->activity('where:authors'));
        $this->assertCount(3, $this->activity('person:sam'));
        $this->assertCount(0, $this->activity('person:ann'));
        $this->assertCount(0, $this->activity('when:<2020-01-01'));

        $change = $this->activityRow($this->ids('entries')[0]);
        $this->assertStringContainsString('First steps', $this->desk->find('activity')->getGrid()->getDetails()['difference']->html($change));
    }

    public function test_the_activity_page_keeps_the_rules_of_every_row(): void
    {
        $this->save(1, ['title' => 'Known']);
        $this->save(2, ['title' => 'Unknown']);
        $this->records()->update($this->request(['values' => ['name' => 'Ada L.']]), 'authors', '1');
        $this->guard->define('entries.view', static fn(object $user, JournaledEntry $entry): bool => (int) $entry->id === 1);
        $this->guard->define('authors.history', static fn(): bool => false);

        $this->assertSame([['Hidden', ''], ['Known', 'Title']], array_map(static fn(array $row): array => [$row['title'], $row['changes']], $this->activity()));
        $this->assertSame('—', strip_tags($this->desk->find('activity')->getGrid()->getDetails()['difference']->html($this->activityRow($this->ids('entries')[1]))));

        $this->pdo->exec('DELETE FROM articles WHERE id IN (1, 2)');
        $this->assertSame(['Hidden', 'Hidden'], array_column($this->activity(), 'title'));
    }

    public function test_the_name_of_a_row_that_is_gone_shows_when_everybody_may_see_all_rows(): void
    {
        $this->save(1, ['title' => 'Soon gone']);
        $this->pdo->exec('DELETE FROM articles WHERE id = 1');
        $this->assertSame([['Soon gone', '']], array_map(static fn(array $row): array => [$row['title'], $row['changes']], $this->activity()));

        $limited = new class extends JournaledResource {
            public function query(): \Phaseolies\Database\Entity\Builder
            {
                return parent::query()->where('views', '>', 5);
            }
        };
        $this->use($limited::class);
        $this->assertSame(['Hidden'], array_column($this->activity(), 'title'));
    }

    public function test_nobody_can_change_the_activity_page(): void
    {
        $access = $this->container->get(Access::class);
        $activity = $this->desk->find('activity');

        $this->assertInstanceOf(ActivityResource::class, $activity);
        $this->assertFalse($this->desk->isOwn($activity));
        $this->assertSame(['export' => 'Export'], $activity->abilities());

        foreach (['create', 'update', 'delete', 'import', 'history', 'undo'] as $action) {
            $this->assertFalse($access->allows($activity, $action), $action);
        }
    }

    public function test_old_changes_are_removed(): void
    {
        foreach (range(1, 3) as $number) {
            $this->save(1, ['title' => "Name {$number}"]);
        }

        $ids = $this->ids('entries');
        $old = date('Y-m-d H:i:s', (int) strtotime('-400 days'));
        $this->pdo->exec("UPDATE desk_changes SET created_at = '{$old}' WHERE id < {$ids[2]}");
        $log = $this->container->get(ChangeLog::class);

        JournaledResource::$describe = static fn(History $history): History => $history->keep(0);
        $this->assertSame(0, $log->prune(new JournaledResource()));
        JournaledResource::$describe = static fn(History $history): History => $history->keep(500);
        $this->assertSame(0, $log->prune(new JournaledResource()));
        JournaledResource::$describe = null;
        $this->assertSame(0, $log->prune(new AuthorResource()));
        $this->assertSame(2, $log->prune(new JournaledResource()));
        $this->assertSame([$ids[2]], $this->ids('entries'));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function texts(): array
    {
        return [
            'a word' => ['the quick fox', 'the slow fox', 'the <del>quick</del><ins>slow</ins> fox'],
            'more at the end' => ['one two', 'one two three', 'one two<ins> three</ins>'],
            'less at the start' => ['one two', 'two', '<del>one </del>two'],
            'the same word again' => ['a a a', 'a a', 'a a<del> a</del>'],
            'nothing in common' => ['old', 'new', '<del>old</del><ins>new</ins>'],
            'two places' => ['a b c d e', 'a x c y e', 'a <del>b</del><ins>x</ins> c <del>d</del><ins>y</ins> e'],
            'words side by side' => ['they read first now', 'they open last now', 'they <del>read first</del><ins>open last</ins> now'],
            'three side by side' => ['a b c', 'x y z', '<del>a b c</del><ins>x y z</ins>'],
            'words that come between' => ['a b', 'a x b y', 'a <ins>x </ins>b<ins> y</ins>'],
            'markup' => ['<i>', '<b>', '&lt;<del>i</del><ins>b</ins>&gt;'],
            'other alphabets' => ['খুব ভালো', 'খুব সুন্দর', null],
            'the same' => ['one', 'one', 'one'],
        ];
    }

    #[DataProvider('texts')]
    public function test_a_text_shows_the_words_that_changed(string $before, string $after, ?string $html): void
    {
        $found = TextDiff::html($before, $after);

        $html === null ? $this->assertStringStartsWith('খুব ', $found) : $this->assertSame($html, $found);
        $this->assertSame($before, html_entity_decode((string) preg_replace('#<ins>.*?</ins>|</?del>#s', '', $found)));
        $this->assertSame($after, html_entity_decode((string) preg_replace('#<del>.*?</del>|</?ins>#s', '', $found)));
    }

    public function test_long_texts_are_compared_quickly_and_shown_in_part(): void
    {
        $long = implode(' ', range(1, 20000));
        $start = microtime(true);
        $html = TextDiff::html($long, str_replace(' 10000 ', ' changed ', $long));

        $this->assertLessThan(400, mb_strlen($html));
        $this->assertStringContainsString('<del>10000</del><ins>changed</ins>', $html);
        $this->assertStringContainsString('…', $html);
        $this->assertLessThan(10000, mb_strlen(TextDiff::html($long, strrev($long))));
        $this->assertLessThan(3, microtime(true) - $start);
    }

    /**
     * @param class-string<Resource> ...$resources
     */
    private function use(string ...$resources): void
    {
        $this->desk = (new DeskManager($this->container->get(Access::class)))->resources(array_values($resources));
        $this->container->instance(DeskManager::class, $this->desk);
    }

    private function records(): RecordController
    {
        return new RecordController($this->desk, $this->container->get(Access::class));
    }

    private function controller(): HistoryController
    {
        return new HistoryController($this->desk, $this->container->get(Access::class), $this->container->get(ChangeLog::class));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function save(int $key, array $values, int $status = 200): void
    {
        $response = $this->records()->update($this->request(['values' => $values]), 'entries', (string) $key);
        $this->assertSame($status, $response->getStatusCode(), (string) $response->getBody());
    }

    /**
     * @return array<string, mixed>
     */
    private function history(int $key, ?int $before = null): array
    {
        return $this->decode($this->controller()->show($this->request([], $before === null ? [] : ['before' => (string) $before]), 'entries', (string) $key));
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private function undo(int $key, string $scope, string $field = '', ?int $id = null, bool $force = false): array
    {
        $response = $this->controller()->undo(
            $this->request(['change' => $id ?? (int) $this->last()->id, 'scope' => $scope, 'field' => $field, 'force' => $force]),
            'entries',
            (string) $key
        );

        return [$response->getStatusCode(), $this->decode($response)];
    }

    private function grid(string $path): GridComponent
    {
        $component = new GridComponent();
        $component->hydrate(['resource' => $path], allowLocked: true);
        $component->mount();

        return $component;
    }

    /**
     * @return list<array<string, string>>
     */
    private function activity(string $filter = ''): array
    {
        $source = $this->desk->find('activity');
        $columns = $source->getGrid()->getColumns();
        $query = new GridQuery($source, $source->getGrid(), $filter);
        $this->assertSame([], $query->filter()->problems);

        return array_map(
            static fn(Change $change): array => array_map(static fn($column): string => str_replace('—', '', trim(strip_tags($column->html($change)))), $columns),
            $query->page(array_values($columns), '', 1, 50)
        );
    }

    private function activityRow(int $id): Change
    {
        $source = $this->desk->find('activity');
        $change = (new GridQuery($source, $source->getGrid()))->find((string) $id);
        $this->assertInstanceOf(Change::class, $change);

        return $change;
    }

    private function last(): Change
    {
        $change = (new Change())->newQuery()->orderBy('id', 'DESC')->first();
        $this->assertInstanceOf(Change::class, $change);

        return $change;
    }

    /**
     * @return list<int>
     */
    protected function ids(string $filter): array
    {
        $changes = (new Change())->newQuery()->where('resource', $filter)->orderBy('id')->get()->all();

        return array_map(static fn(Change $change): int => (int) $change->id, array_values($changes));
    }

    private function entry(int $key): JournaledEntry
    {
        $entry = (new JournaledEntry())->newQuery()->where('id', $key)->first();
        $this->assertInstanceOf(JournaledEntry::class, $entry);

        return $entry;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     */
    private function request(array $body = [], array $query = []): Request
    {
        return new Request($query, [], [], [], [], [], (string) json_encode($body));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(JsonResponse $response): array
    {
        return json_decode((string) $response->getBody(), true);
    }

    private function statusOf(\Closure $call): int
    {
        try {
            $call();
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }

        return 200;
    }
}
