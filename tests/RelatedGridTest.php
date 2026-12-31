<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Http\RelatedController;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\JournalResource;
use Doppar\Desk\Tests\Support\LabelResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

final class RelatedGridTest extends TestCase
{
    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        AuthorResource::$related = [RelatedGrid::make('articles')->resource(ArticleResource::class)->attachable()->detachable()];
        JournalResource::$related = [RelatedGrid::make('labels')];
        $this->restart();
    }

    public function test_it_shows_the_rows_of_one_row(): void
    {
        $this->assertSame([3, 2], $this->keys('authors:1:articles'));
        $this->assertSame([1], $this->keys('authors:2:articles'));
        $this->assertSame([1, 2], $this->keys('journal:1:labels'));
        $this->assertSame([], $this->keys('journal:4:labels'));
    }

    public function test_the_conditions_of_the_relation_count(): void
    {
        JournalResource::$related = [RelatedGrid::make('popularLabels')];
        $this->restart();

        $this->assertSame([1], $this->keys('journal:1:popularLabels'));
    }

    public function test_an_address_that_leads_nowhere_finds_nothing(): void
    {
        foreach (['authors:99:articles', 'authors:1:nothing', 'nothing:1:articles', 'authors:articles', 'authors::articles', ':', '::', 'articles:1:author'] as $path) {
            $this->assertNull($this->desk->find($path), $path);
        }
    }

    public function test_a_row_of_another_parent_cannot_be_reached(): void
    {
        $request = $this->request();

        $this->assertSame(404, $this->statusOf(fn() => $this->records()->show($request, 'authors:1:articles', '1')));
        $this->assertSame(404, $this->statusOf(fn() => $this->records()->update($this->request(['values' => ['title' => 'Taken']]), 'authors:1:articles', '1')));
        $this->assertSame('First steps', $this->article(1)->title);
    }

    public function test_a_new_row_belongs_to_the_parent(): void
    {
        $answer = $this->decode($this->records()->store($this->request(['values' => ['title' => 'Written here', 'status' => '1', 'author' => ['2']]]), 'authors:1:articles'));

        $this->assertSame('Article created.', $answer['message']);
        $this->assertSame(1, (int) $this->article(5)->author_id);
    }

    public function test_a_new_row_is_linked_through_the_table_between(): void
    {
        $answer = $this->decode($this->records()->store($this->request(['values' => ['name' => 'Fresh']]), 'journal:2:labels'));

        $this->assertSame('Label created.', $answer['message']);
        $this->assertSame([1, 4], $this->keys('journal:2:labels'));
    }

    public function test_the_field_and_the_column_of_the_parent_are_left_out(): void
    {
        $source = $this->source('authors:1:articles');

        $this->assertArrayNotHasKey('author', $source->getForm()->getFields());
        $this->assertArrayHasKey('labels', $source->getForm()->getFields());
        $this->assertTrue($source->getGrid()->getColumns()['author.name']->isHidden());
        $this->assertSame('lg', $source->getForm()->getModal());
        $this->assertArrayHasKey('author', $this->desk->find('articles')->getForm()->getFields());
        $this->assertFalse($this->desk->find('articles')->getGrid()->getColumns()['author.name']->isHidden());
    }

    public function test_the_grid_and_the_form_can_be_changed_for_the_place(): void
    {
        JournalResource::$related = [
            RelatedGrid::make('labels')->label('Topics')->grid(static fn($grid) => $grid->perPage(25))->form(static fn($form) => $form->modal('sm')),
        ];
        $this->restart();
        $source = $this->source('journal:1:labels');

        $this->assertSame('Topics', $source->label());
        $this->assertSame(25, $source->getGrid()->getPerPage());
        $this->assertSame('sm', $source->getForm()->getModal());
    }

    public function test_only_rows_outside_the_relation_can_be_picked(): void
    {
        $choices = $this->decode($this->attaching()->choices($this->request(), 'journal:2:labels'))['choices'];

        $this->assertSame(['News', 'Unused'], array_column($choices, 'label'));
    }

    public function test_it_attaches_several_rows(): void
    {
        $this->assertSame('2 labels attached.', $this->attach('journal:2:labels', ['2', '3'])['message']);
        $this->assertSame([1, 2, 3], $this->keys('journal:2:labels'));

        $this->assertSame('1 article attached.', $this->attach('authors:2:articles', ['4'])['message']);
        $this->assertSame(2, (int) $this->article(4)->author_id);
    }

    public function test_rows_that_come_and_go_are_in_the_history_of_both(): void
    {
        $this->attach('journal:2:labels', ['2', '3']);
        $this->detach('journal:2:labels', '2');
        $this->attach('authors:2:articles', ['4']);
        $this->detach('authors:2:articles', '4');

        $this->assertSame([
            ['updated', '', ['labels' => ['from' => ['1'], 'to' => ['1', '2', '3']]]],
            ['updated', '', ['labels' => ['from' => ['1', '2', '3'], 'to' => ['1', '3']]]],
        ], $this->changesOf('journal', 2));
        $this->assertSame([], $this->changesOf('labels', 2));
        $this->assertSame([
            ['updated', '', ['articles' => ['label' => 'Articles', 'added' => ['Fourth "one"']]]],
            ['updated', '', ['articles' => ['label' => 'Articles', 'removed' => ['Fourth "one"']]]],
        ], $this->changesOf('authors', 2));
        $this->assertSame([
            ['updated', 'Attach', ['author' => ['from' => [], 'to' => ['2']]]],
            ['updated', 'Detach', ['author' => ['from' => ['2'], 'to' => []]]],
        ], $this->changesOf('articles', 4));
    }

    public function test_it_refuses_what_cannot_be_attached(): void
    {
        $this->assertArrayHasKey('errors', $this->attach('journal:2:labels', []));
        $this->assertArrayHasKey('errors', $this->attach('journal:2:labels', ['1']));
        $this->assertArrayHasKey('errors', $this->attach('journal:2:labels', ['99']));
        $this->assertArrayHasKey('errors', $this->attach('journal:2:labels', ['1', '2', '3', '4']));
        $this->assertSame([1], $this->keys('journal:2:labels'));
        $this->assertSame(404, $this->statusOf(fn() => $this->attaching()->show('articles')));
    }

    public function test_it_detaches_a_row_and_keeps_it(): void
    {
        $this->assertSame(200, $this->detach('journal:1:labels', '1')['status']);
        $this->assertSame([2], $this->keys('journal:1:labels'));
        $this->assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM labels')->fetchColumn());
        $this->assertSame([1], $this->keys('journal:2:labels'));

        $this->detach('authors:1:articles', '2');
        $this->assertNull($this->article(2)->author_id);
        $this->assertSame([3], $this->keys('authors:1:articles'));
    }

    public function test_attaching_a_row_that_belongs_to_somebody_is_not_offered_by_itself(): void
    {
        AuthorResource::$related = [RelatedGrid::make('articles')->resource(ArticleResource::class)];
        $this->restart();
        $source = $this->source('authors:1:articles');

        $this->assertFalse($source->canAttach());
        $this->assertArrayNotHasKey('detach-related', $source->getGrid()->getActions());
        $this->assertTrue($this->source('journal:1:labels')->canAttach());
    }

    public function test_a_grid_can_be_read_only(): void
    {
        JournalResource::$related = [RelatedGrid::make('labels')->attachable()->readOnly()];
        $this->restart();
        $source = $this->source('journal:1:labels');
        $access = $this->container->get(Access::class);

        $this->assertTrue($access->allows($source, 'view'));
        $this->assertFalse($access->allows($source, 'create'));
        $this->assertFalse($access->allows($source, 'update', $source->newEntity()));
        $this->assertFalse($access->allows($source, 'delete', $source->newEntity()));
        $this->assertSame(403, $this->statusOf(fn() => $this->attaching()->show('journal:1:labels')));
        $this->assertTrue($access->allows($this->desk->find('labels'), 'create'));
    }

    public function test_who_may_not_change_the_parent_cannot_change_its_links(): void
    {
        $this->guard->define('journal.update', static fn(object $user): bool => false);
        $source = $this->source('journal:1:labels');

        $this->assertFalse($source->canAttach());
        $this->assertFalse($source->canDetach());
        $this->assertFalse($this->container->get(Access::class)->allows($source, 'create'));
        $this->assertSame(403, $this->statusOf(fn() => $this->attaching()->store($this->request(['values' => ['rows' => ['3']]]), 'journal:1:labels')));
        $this->assertSame([1, 2], $this->keys('journal:1:labels'));
    }

    public function test_who_may_not_see_the_parent_or_the_rows_sees_no_grid(): void
    {
        $this->guard->define('labels.view', static fn(object $user): bool => false);
        $this->assertSame([], $this->desk->related($this->desk->find('journal'), $this->article(1)));
        $this->assertSame(403, $this->statusOf(fn() => (new GridController($this->desk, $this->container->get(Access::class)))->counts('journal:1:labels', $this->container->get(\Doppar\Desk\Views\ViewStore::class))));

        $this->guard->define('authors.view', static fn(object $user): bool => false);
        $this->assertNull($this->desk->find('authors:1:articles'));
    }

    public function test_a_grid_can_be_left_out_for_some_rows(): void
    {
        JournalResource::$related = [RelatedGrid::make('labels')->visible(static fn(Article $article): bool => $article->id === 1)];
        $this->restart();

        $this->assertSame(['labels'], array_keys($this->desk->related($this->desk->find('journal'), $this->article(1))));
        $this->assertSame([], $this->desk->related($this->desk->find('journal'), $this->article(2)));
        $this->assertNull($this->desk->find('journal:2:labels'));
    }

    public function test_saved_views_are_shared_by_every_parent(): void
    {
        $this->assertSame('journal.labels', $this->source('journal:1:labels')->storageKey());
        $this->assertSame('journal.labels', $this->source('journal:2:labels')->storageKey());
        $this->assertSame('labels', $this->source('journal:2:labels')->slug());
    }

    public function test_a_resource_can_stay_out_of_the_menu(): void
    {
        $slugs = array_map(static fn($resource): string => $resource->slug(), array_merge(...array_values($this->desk->menu())));

        $this->assertContains('journal', $slugs);
        $this->assertNotContains('labels', $slugs);
        $this->assertNotNull($this->desk->find('labels'));
    }

    public function test_mistakes_of_the_developer_are_explained(): void
    {
        foreach (['author' => 'cannot be shown as a grid', 'nothing' => 'has no relation'] as $relation => $message) {
            JournalResource::$related = [RelatedGrid::make($relation)];
            $this->restart();

            try {
                $this->desk->related($this->desk->find('journal'), $this->article(1));
                $this->fail("The relation {$relation} was accepted.");
            } catch (\LogicException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }

        JournalResource::$related = [RelatedGrid::make('labels')];
        $this->restart([JournalResource::class]);
        $this->expectExceptionMessage('php pool make:desk Label');
        $this->desk->related($this->desk->find('journal'), $this->article(1));
    }

    public function test_the_address_keeps_the_key_whole(): void
    {
        $source = $this->source('journal:1:labels');

        $this->assertStringEndsWith('/desk/journal:1:labels', $this->desk->resourceUrl($source));
        $this->assertStringEndsWith('/desk/journal:1:labels/create', $this->desk->recordUrl($source));
    }

    public function test_a_saved_row_only_answers_with_the_details_on_its_page(): void
    {
        $save = fn(): array => $this->decode($this->records()->update($this->request(['values' => ['title' => 'Saved']]), 'journal', '1'));
        $this->assertArrayNotHasKey('labels', $save()['details']);

        JournalResource::$related = [];
        $this->restart();
        $this->assertArrayHasKey('labels', $save()['details']);
    }

    /**
     * @param list<class-string>|null $resources
     */
    private function restart(?array $resources = null): void
    {
        $access = $this->container->get(Access::class);
        $this->desk = (new DeskManager($access))->resources($resources ?? [ArticleResource::class, AuthorResource::class, JournalResource::class, LabelResource::class]);
        $this->container->instance(DeskManager::class, $this->desk);
    }

    private function source(string $path): RelatedResource
    {
        $source = $this->desk->find($path);
        $this->assertInstanceOf(RelatedResource::class, $source);

        return $source;
    }

    /**
     * @return list<int>
     */
    private function keys(string $path): array
    {
        $source = $this->source($path);
        $keys = array_map(static fn($row): int => (int) $row->getKey(), array_values((new GridQuery($source, $source->getGrid()))->rows()->get()->all()));
        str_ends_with($path, 'articles') ? rsort($keys) : sort($keys);

        return $keys;
    }

    private function records(): RecordController
    {
        return new RecordController($this->desk, $this->container->get(Access::class));
    }

    private function attaching(): RelatedController
    {
        return new RelatedController($this->desk, $this->container->get(Access::class));
    }

    /**
     * @param list<string> $rows
     * @return array<string, mixed>
     */
    private function attach(string $path, array $rows): array
    {
        return $this->decode($this->attaching()->store($this->request(['values' => ['rows' => $rows]]), $path));
    }

    /**
     * @return array<string, mixed>
     */
    private function detach(string $path, string $key): array
    {
        return $this->decode($this->records()->run($this->request(['name' => 'detach-related']), $path, $key));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(array $body = []): Request
    {
        return new Request([], [], [], [], [], [], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(JsonResponse $response): array
    {
        return ['status' => $response->getStatusCode()] + json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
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

    private function article(int $key): Article
    {
        return Article::find($key);
    }
}
