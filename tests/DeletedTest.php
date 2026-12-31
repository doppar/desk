<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Http\ExportController;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Import\Importer;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\Entry;
use Doppar\Desk\Tests\Support\EntryPolicy;
use Doppar\Desk\Tests\Support\EntryResource;
use Doppar\Desk\Tests\Support\WriterResource;
use Doppar\Desk\Views\ViewStore;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\RedirectResponse;

final class DeletedTest extends TestCase
{
    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo->exec('ALTER TABLE articles ADD deleted_at TIMESTAMP NULL');
        $this->pdo->exec("UPDATE articles SET deleted_at = '2026-12-20 10:00:00' WHERE id = 2");
        $this->pdo->exec("UPDATE articles SET deleted_at = '2026-12-28 10:00:00' WHERE id = 3");
        EntryResource::$isRestorable = null;
        WriterResource::$isReadOnly = false;
        $this->use(EntryResource::class, ArticleResource::class, WriterResource::class);
    }

    public function test_deleted_rows_have_a_grid_of_their_own(): void
    {
        $this->assertSame([4, 1], $this->keys('entries'));
        $this->assertSame([3, 2], $this->keys('entries:deleted'));
        $this->assertSame([2], $this->keys('entries:deleted', 'title:second'));
        $this->assertSame([3], $this->keys('entries:deleted', 'deleted:>2026-12-25'));
    }

    public function test_an_entity_without_deleted_rows_has_no_such_grid(): void
    {
        foreach (['articles:deleted', 'entries:deleted:deleted', ':deleted', 'nothing:deleted', 'entries:9:deleted'] as $path) {
            $this->assertNull($this->desk->find($path), $path);
        }

        $this->assertArrayNotHasKey('restore', $this->desk->find('articles')->abilities());
    }

    public function test_the_grid_shows_when_a_row_was_deleted_and_changes_nothing_else(): void
    {
        $grid = $this->deleted()->getGrid();

        $this->assertSame(['id', 'title', 'deleted_at', 'author.name'], array_slice(array_keys($grid->getColumns()), 0, 4));
        $this->assertSame(['restore', 'force-delete'], array_keys($grid->getActions()));
        $this->assertSame([], $grid->getViews());
        $this->assertArrayNotHasKey('deleted_at', $this->desk->find('entries')->getGrid()->getColumns());

        foreach (['create', 'update', 'import', 'delete', 'publish'] as $action) {
            $this->assertFalse($this->access()->allows($this->deleted(), $action), $action);
        }

        $this->assertFalse(Importer::isOffered($this->deleted(), $this->access()));
    }

    public function test_the_question_says_if_a_row_can_be_restored(): void
    {
        $question = fn(string $slug, int $count = 1): ?string => $this->desk->find($slug)->getGrid()->getActions()['delete']->question($count);

        $this->assertSame('Delete this row? It can be restored later.', $question('entries'));
        $this->assertSame('Delete 2 rows? They can be restored later.', $question('entries', 2));
        $this->assertSame('Delete this row? This cannot be undone.', $question('articles'));
        $this->assertSame('Sure?', DeleteAction::make()->confirm('Sure?')->recoverable()->question());

        EntryResource::$isRestorable = false;
        $this->assertSame('Delete this row? This cannot be undone.', $question('entries'));
        $this->assertNull($this->desk->find('entries:deleted'));
    }

    public function test_a_grid_that_deletes_nothing_offers_no_deleted_rows(): void
    {
        $resource = new class extends EntryResource {
            public function grid(\Doppar\Desk\Grid\Grid $grid): \Doppar\Desk\Grid\Grid
            {
                return parent::grid($grid)->actions([]);
            }
        };

        $this->assertFalse($resource->keepsDeleted());
        EntryResource::$isRestorable = true;
        $this->assertTrue($resource->keepsDeleted());
    }

    public function test_rows_are_restored(): void
    {
        $this->grid('entries:deleted')->run('restore', '=2,3,1');

        $this->assertSame([4, 3, 2, 1], $this->keys('entries'));
        $this->assertNull(Entry::find(2)->deleted_at);
    }

    public function test_rows_are_deleted_forever(): void
    {
        $this->grid('entries:deleted')->run('force-delete', '=2,1');

        $this->assertSame([3], $this->keys('entries:deleted'));
        $this->assertSame('3', (string) $this->pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn());
        $this->assertSame([4, 1], $this->keys('entries'));
    }

    public function test_every_matching_row_can_be_restored_at_once(): void
    {
        $this->grid('entries:deleted', ['filter' => 'title:third'])->run('restore', '*');

        $this->assertSame([2], $this->keys('entries:deleted'));
    }

    public function test_a_deletion_can_be_undone(): void
    {
        $grid = $this->grid('entries');
        $grid->run('delete', '=1,4');

        $this->assertSame(['message' => '2 rows deleted.', 'tone' => 'success', 'undo' => ['1', '4']], $this->message($grid));
        $this->assertSame([], $this->keys('entries'));

        $grid->restore('=1,4');

        $this->assertSame('2 rows restored.', $this->message($grid)['message']);
        $this->assertSame([], $this->message($grid)['undo']);
        $this->assertSame([4, 1], $this->keys('entries'));
    }

    public function test_an_undo_restores_no_row_that_is_out_of_reach(): void
    {
        $this->guard->define('entries.restore', static fn(object $user, Entry $entry): bool => (int) $entry->id === 1);
        $grid = $this->grid('entries');
        $grid->run('delete', '=1,4');

        $this->assertSame(['1'], $this->message($grid)['undo']);

        $grid->restore('=1,4');
        $grid->restore('*');

        $this->assertSame([1], $this->keys('entries'));

        $other = $this->grid('articles');
        $other->run('delete', '=1');
        $this->assertSame([], $this->message($other)['undo']);
    }

    public function test_abilities_decide_who_sees_and_restores_deleted_rows(): void
    {
        $this->guard->define('entries.forceDelete', static fn(object $user): bool => false);
        $this->grid('entries:deleted')->run('force-delete', '=2');
        $this->assertSame([3, 2], $this->keys('entries:deleted'));

        $this->guard->define('entries.restore', static fn(object $user): bool => false);
        $this->assertNull($this->desk->find('entries:deleted'));
        $this->assertNull($this->counts('entries')['deleted']);
    }

    public function test_a_rule_that_needs_a_row_is_asked_for_each_row(): void
    {
        $this->guard->authorize(Entry::class, EntryPolicy::class);
        $entries = $this->desk->find('entries');

        $this->assertTrue($this->access()->allows($entries, 'update'));
        $this->assertTrue($this->access()->allows($entries, 'update', Entry::find(1)));
        $this->assertFalse($this->access()->allows($entries, 'update', Entry::find(4)));
        $this->assertFalse($this->access()->allows($entries, 'forceDelete'));

        $grid = $this->grid('entries:deleted');
        $grid->run('restore', '=2,3');

        $this->assertSame('1 row restored. 1 skipped.', $this->message($grid)['message']);
        $this->assertSame([2], $this->keys('entries:deleted'));
    }

    public function test_the_page_of_a_deleted_row_restores_it(): void
    {
        $answer = $this->perform('entries:deleted', '2', 'restore');

        $this->assertSame('1 row restored.', $answer['message']);
        $this->assertStringEndsWith('/desk/entries/record/2', $answer['url']);

        $answer = $this->perform('entries', '2', 'delete');

        $this->assertSame(['2'], $answer['undo']);
        $this->assertStringEndsWith('/desk/entries', $answer['url']);

        $answer = $this->perform('entries:deleted', '2', 'force-delete');

        $this->assertSame([], $answer['undo']);
        $this->assertStringEndsWith('/desk/entries:deleted', $answer['url']);
    }

    public function test_the_old_address_of_a_deleted_row_leads_to_its_new_page(): void
    {
        $response = $this->records()->show(new Request(), 'entries', '2');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringEndsWith('/desk/entries:deleted/record/2', (string) $response->headers->get('Location'));

        $this->expectException(HttpException::class);
        $this->records()->show(new Request(), 'entries', '99');
    }

    public function test_a_deleted_row_cannot_be_changed(): void
    {
        $this->expectException(HttpException::class);
        $this->records()->update(new Request([], [], [], [], [], [], '{"values":{"title":"Changed"}}'), 'entries:deleted', '2');
    }

    public function test_files_stay_until_a_row_is_deleted_forever(): void
    {
        $folder = $this->container->storagePath('app/articles');
        is_dir($folder) || mkdir($folder, 0777, true);
        file_put_contents("{$folder}/kept.png", 'x');
        $this->pdo->exec("UPDATE articles SET title = 'articles/kept.png' WHERE id = 1");
        $this->use((new class extends EntryResource {
            protected ?string $slug = 'entries';

            public function form(Form $form): Form
            {
                return $form->fields([ImageField::make('title')->disk('local')->directory('articles')]);
            }
        })::class);

        $this->grid('entries')->run('delete', '=1');
        $this->assertFileExists("{$folder}/kept.png");

        $this->grid('entries:deleted')->run('force-delete', '=1');
        $this->assertFileDoesNotExist("{$folder}/kept.png");
    }

    public function test_the_rows_of_one_row_have_deleted_rows_too(): void
    {
        $this->assertSame([3, 2], $this->keys('writers:1:entries:deleted'));
        $this->assertNull($this->desk->find('writers:9:entries:deleted'));
        $this->assertSame([], $this->keys('writers:2:entries:deleted'));

        $this->grid('writers:2:entries:deleted')->run('restore', '=2');
        $this->assertSame([3, 2], $this->keys('entries:deleted'));

        $this->grid('writers:1:entries:deleted')->run('restore', '=2');
        $this->assertSame([2], $this->keys('writers:1:entries'));

        WriterResource::$isReadOnly = true;
        $this->assertNull($this->desk->find('writers:1:entries:deleted'));
    }

    public function test_the_tabs_know_how_many_rows_are_deleted(): void
    {
        $this->assertSame(['counts' => ['' => 2, 'drafts' => 0], 'deleted' => 2], $this->counts('entries'));
        $this->assertSame(['counts' => [], 'deleted' => null], $this->counts('entries:deleted'));
        $this->assertNull($this->counts('articles')['deleted']);
    }

    public function test_deleted_rows_are_exported(): void
    {
        $response = (new ExportController($this->desk, $this->access()))->store(new Request([], ['columns' => 'id,title']), 'entries:deleted');
        ob_start();
        $response->sendContent();

        $this->assertSame("\u{FEFF}Id,Title\n3,\"Third time\"\n2,\"Second look\"\n", (string) ob_get_clean());
    }

    public function test_a_role_can_allow_to_restore(): void
    {
        $abilities = $this->desk->find('entries')->abilities();

        $this->assertSame(['restore' => 'Restore', 'forceDelete' => 'Delete forever'], array_slice($abilities, -4, 2));
    }

    /**
     * @param class-string<Resource> ...$resources
     */
    private function use(string ...$resources): void
    {
        $this->desk = (new DeskManager($this->access()))->resources(array_values($resources));
        $this->container->instance(DeskManager::class, $this->desk);
    }

    private function access(): Access
    {
        return $this->container->get(Access::class);
    }

    private function deleted(): DeletedResource
    {
        $deleted = $this->desk->find('entries:deleted');
        $this->assertInstanceOf(DeletedResource::class, $deleted);

        return $deleted;
    }

    /**
     * @return list<int>
     */
    private function keys(string $path, string $filter = ''): array
    {
        $source = $this->desk->find($path);
        $this->assertNotNull($source, $path);
        $query = new GridQuery($source, $source->getGrid(), $filter);
        $this->assertSame([], $query->filter()->problems);

        return array_map(intval(...), $query->keys($source->getGrid()->getSort()));
    }

    /**
     * @param array<string, mixed> $state
     */
    private function grid(string $path, array $state = []): GridComponent
    {
        $component = new GridComponent();
        $component->hydrate(['resource' => $path, ...$state], allowLocked: true);
        $component->mount();

        return $component;
    }

    /**
     * @return array<string, mixed>
     */
    private function message(GridComponent $grid): array
    {
        $events = array_filter($grid->getBrowserEvents(), static fn(array $event): bool => $event['name'] === 'desk:toast');

        return array_last($events)['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function perform(string $path, string $key, string $action): array
    {
        $response = $this->records()->run(new Request([], [], [], [], [], [], (string) json_encode(['name' => $action])), $path, $key);

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function counts(string $path): array
    {
        $response = (new GridController($this->desk, $this->access()))->counts($path, app(ViewStore::class));

        return json_decode((string) $response->getBody(), true);
    }

    private function records(): RecordController
    {
        return new RecordController($this->desk, $this->access());
    }
}
