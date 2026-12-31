<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\ChangedMeanwhile;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

final class FormTest extends TestCase
{
    public function test_it_creates_a_row_with_its_relations(): void
    {
        $answer = $this->store(['title' => '  A new one ', 'status' => '1', 'views' => '12', 'created_at' => '2026-12-31 18:00', 'author' => ['2'], 'labels' => ['1', '3']]);

        $this->assertSame(200, $answer['status']);
        $this->assertSame('Article created.', $answer['message']);
        $this->assertStringEndsWith('/desk/articles/record/5', $answer['url']);

        $row = $this->row(5);
        $this->assertSame('A new one', $row['title']);
        $this->assertSame([1, 12, 2], [(int) $row['status'], (int) $row['views'], (int) $row['author_id']]);
        $this->assertStringStartsWith('2026-12-31 18:00', (string) $row['created_at']);
        $this->assertSame([1, 3], $this->labels(5));
    }

    public function test_what_is_left_empty_stays_empty(): void
    {
        $this->assertSame(200, $this->store(['title' => 'Only a title'])['status']);

        $row = $this->row(5);
        $this->assertSame(0, (int) $row['status']);
        $this->assertNull($row['author_id']);
        $this->assertNull($row['created_at']);
        $this->assertSame([], $this->labels(5));
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function wrongValues(): array
    {
        return [
            'nothing' => ['title', '   '],
            'too short' => ['title', 'ab'],
            'too long' => ['title', str_repeat('x', 61)],
            'in use' => ['title', 'First steps'],
            'a list for a line' => ['title', ['First']],
            'an unknown option' => ['status', '7'],
            'not a number' => ['views', '12 apples'],
            'too low' => ['views', '-1'],
            'no such day' => ['created_at', '2026-02-31 10:00'],
            'no such row' => ['author', ['99']],
            'no such rows' => ['labels', ['1', '99']],
            'two for one' => ['author', ['1', '2']],
        ];
    }

    #[DataProvider('wrongValues')]
    public function test_it_refuses_a_wrong_value(string $name, mixed $value): void
    {
        $answer = $this->store([$name => $value] + ['title' => 'A good title', 'status' => '1']);

        $this->assertSame(422, $answer['status']);
        $this->assertSame([$name], array_keys($answer['errors']));
        $this->assertSame(4, $this->total());
    }

    public function test_it_changes_a_row_and_answers_with_what_was_saved(): void
    {
        $answer = $this->update(1, ['title' => 'New steps', 'labels' => ['3']]);

        $this->assertSame(200, $answer['status']);
        $this->assertSame('New steps', $answer['title']);
        $this->assertSame('New steps', $answer['values']['title']);
        $this->assertSame($this->versions(1), $answer['versions']);
        $this->assertSame('New steps', $this->row(1)['title']);
        $this->assertSame([3], $this->labels(1));
        $this->assertSame(10, (int) $this->row(1)['views']);
    }

    public function test_the_answers_follow_the_language(): void
    {
        app(Languages::class)->use('ar');

        $this->assertSame('تم حفظ Article.', $this->update(1, ['title' => 'New steps'])['message']);
        $this->assertSame('تم إنشاء Article.', $this->store(['title' => 'A new one', 'status' => '1', 'author' => ['2']])['message']);
    }

    public function test_a_row_may_keep_its_own_unique_value(): void
    {
        $this->assertSame(200, $this->update(1, ['title' => 'First steps', 'status' => '0'])['status']);
        $this->assertSame(422, $this->update(1, ['title' => 'Second look'])['status']);
    }

    public function test_an_unchanged_value_does_not_undo_what_somebody_else_wrote(): void
    {
        $versions = $this->versions(1);
        $this->pdo->exec("UPDATE articles SET title = 'By a colleague' WHERE id = 1");

        $answer = $this->update(1, ['title' => 'First steps', 'status' => '0'], $versions);

        $this->assertSame(200, $answer['status']);
        $this->assertSame('By a colleague', $answer['values']['title']);
        $this->assertSame(['By a colleague', 0], [$this->row(1)['title'], (int) $this->row(1)['status']]);
    }

    public function test_it_asks_before_it_replaces_what_somebody_else_wrote(): void
    {
        $versions = $this->versions(1);
        $this->pdo->exec("UPDATE articles SET title = 'By a colleague' WHERE id = 1");

        $answer = $this->update(1, ['title' => 'By me'], $versions);
        $this->assertSame(409, $answer['status']);
        $this->assertStringContainsString('Title', $answer['message']);
        $this->assertSame('By a colleague', $this->row(1)['title']);

        $this->assertSame(200, $this->update(1, ['title' => 'By me'], $versions, true)['status']);
        $this->assertSame('By me', $this->row(1)['title']);
    }

    public function test_two_people_may_write_the_same(): void
    {
        $versions = $this->versions(1);
        $this->pdo->exec("UPDATE articles SET title = 'The same' WHERE id = 1");

        $this->assertSame(200, $this->update(1, ['title' => 'The same'], $versions)['status']);
    }

    public function test_a_hidden_field_is_not_saved(): void
    {
        $this->assertSame(200, $this->update(2, ['views' => '900'])['status']);
        $this->assertSame(500, (int) $this->row(2)['views']);

        $this->assertSame(200, $this->update(2, ['status' => '1', 'views' => '900'])['status']);
        $this->assertSame(900, (int) $this->row(2)['views']);
    }

    public function test_only_the_fields_of_the_form_can_be_written(): void
    {
        $form = (new Form())->fields([TextField::make('title')->locked(), ToggleField::make('status')]);
        $article = $this->article(1);

        (new FormWriter($form))->save($article, ['title' => 'Locked', 'views' => '9999', 'id' => '77', 'status' => '0']);

        $row = $this->row(1);
        $this->assertSame(['First steps', 10, 0], [$row['title'], (int) $row['views'], (int) $row['status']]);
        $this->assertSame(4, $this->total());
    }

    public function test_a_field_without_a_column_is_checked_but_not_saved(): void
    {
        $form = (new Form())->fields([TextField::make('title')->required(), TextField::make('note')->rules('min:3')->notSaved()]);
        $article = $this->article(1);

        try {
            (new FormWriter($form))->save($article, ['title' => 'Changed', 'note' => 'x']);
            $this->fail('A short note was accepted.');
        } catch (InvalidForm $exception) {
            $this->assertSame(['note'], array_keys($exception->errors));
        }

        (new FormWriter($form))->save($article, ['title' => 'Changed', 'note' => 'Long enough'], (new FormWriter($form))->versions($article));
        $this->assertSame('Changed', $this->article(1)->title);

        $new = (new FormWriter($form))->save(new Article(), ['title' => 'New', 'note' => 'Long enough']);
        $this->assertArrayNotHasKey('note', $new->getAttributes());
    }

    public function test_fields_can_be_for_one_of_the_two_forms(): void
    {
        $form = (new Form())->fields([TextField::make('title')->onlyOnCreate(), ToggleField::make('status')->onlyOnEdit()]);

        $this->assertSame(['title'], array_keys($form->getFieldsFor(true)));
        $this->assertSame(['status'], array_keys($form->getFieldsFor(false)));
    }

    public function test_the_hooks_run_around_saving_and_undo_it_together(): void
    {
        $seen = [];
        $form = (new Form())->fields([TextField::make('title')])
            ->saving(function (Article $article, bool $isNew) use (&$seen): void {
                $seen[] = $isNew;
                $article->views = 77;
            });
        (new FormWriter($form))->save($this->article(1), ['title' => 'With a hook']);
        $this->assertSame([false], $seen);
        $this->assertSame(77, (int) $this->row(1)['views']);

        $form->saved(fn() => throw new \RuntimeException('Too late.'));

        try {
            (new FormWriter($form))->save($this->article(1), ['title' => 'Never kept']);
            $this->fail('The error is hidden.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Too late.', $exception->getMessage());
        }

        $this->assertSame('With a hook', $this->row(1)['title']);
    }

    public function test_a_password_is_hashed_never_shown_and_kept_when_empty(): void
    {
        $form = (new Form())->fields([PasswordField::make('title')->required()]);
        $field = $form->getFields()['title'];

        $this->assertStringNotContainsString('First steps', $field->html($field->value($this->article(1)), false));

        (new FormWriter($form))->save($this->article(1), ['title' => '']);
        $this->assertSame('First steps', $this->row(1)['title']);

        (new FormWriter($form))->save($this->article(1), ['title' => 'a long value']);
        $this->assertSame('hashed:a long value', $this->row(1)['title']);

        $this->expectException(InvalidForm::class);
        (new FormWriter($form))->save(new Article(), ['title' => '']);
    }

    public function test_a_field_that_cannot_be_written_is_a_mistake_of_the_developer(): void
    {
        $this->expectException(\LogicException::class);

        (new FormWriter((new Form())->fields([TextField::make('stock')])))->save($this->article(1), ['stock' => '5']);
    }

    public function test_the_html_of_a_field_is_escaped(): void
    {
        $html = TextField::make('title')->label('<b>')->help('<i>')->prefix('<u>')->html('"><script>', false);

        foreach (['<b>', '<i>&', '<u>', '"><script>'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
    }

    public function test_the_abilities_decide_who_may_write(): void
    {
        $this->guard->define('articles.create', static fn(object $user): bool => false);
        $this->guard->define('articles.update', static fn(object $user, ?Article $article = null): bool => $article?->id === 2);
        $this->guard->define('articles.delete', static fn(object $user, ?Article $article = null): bool => $article?->id === 2);

        $this->assertSame(200, $this->update(2, ['title' => 'Allowed'])['status']);
        $this->assertSame(403, $this->statusOf(fn() => $this->update(1, ['title' => 'Refused'])));
        $this->assertSame(403, $this->statusOf(fn() => $this->store(['title' => 'Refused'])));
        $this->assertSame(403, $this->statusOf(fn() => $this->controller()->create($this->request(), 'articles')));
        $this->assertSame(403, $this->statusOf(fn() => $this->choices('author')));
        $this->assertSame(403, $this->statusOf(fn() => $this->act('delete', 1)));
        $this->assertSame(404, $this->statusOf(fn() => $this->update(99, ['title' => 'Nobody'])));
        $this->assertSame('First steps', $this->row(1)['title']);
    }

    public function test_a_row_that_may_not_be_seen_has_no_page(): void
    {
        $this->guard->define('articles.view', static fn(object $user, ?Article $article = null): bool => $article === null || $article->id === 2);

        $this->assertSame(403, $this->statusOf(fn() => $this->controller()->show($this->request(), 'articles', '1')));
        $this->assertSame(403, $this->statusOf(fn() => $this->update(1, ['title' => 'Refused'])));
    }

    public function test_it_runs_an_action_and_says_where_to_go(): void
    {
        $answer = $this->act('publish', 2);
        $this->assertSame(200, $answer['status']);
        $this->assertStringEndsWith('/desk/articles/record/2', $answer['url']);

        $answer = $this->act('delete', 2);
        $this->assertStringEndsWith('/desk/articles', $answer['url']);
        $this->assertSame(3, $this->total());

        $answer = $this->act('break', 1);
        $this->assertSame([422, 'It does not work.'], [$answer['status'], $answer['message']]);
        $this->assertSame('First steps', $this->row(1)['title']);
        $this->assertSame(403, $this->statusOf(fn() => $this->act('nothing', 1)));
    }

    public function test_the_choices_of_a_relation_can_be_searched(): void
    {
        $this->assertSame(['Ada', 'Grace Hopper'], array_column($this->choices('author'), 'label'));
        $this->assertSame(['Grace Hopper'], array_column($this->choices('author', 'hopp'), 'label'));
        $this->assertSame([], $this->choices('author', 'nobody'));
        $this->assertCount($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 2 : 0, $this->choices('author', '%'));
        $this->assertSame([], $this->choices('title'));
    }

    public function test_the_database_never_speaks_to_people(): void
    {
        $this->pdo->exec('DROP TABLE article_label');

        $answer = $this->store(['title' => 'Half a row', 'labels' => ['1']]);

        $this->assertSame([422, 'The database refused the change.'], [$answer['status'], $answer['message']]);
        $this->assertSame(4, $this->total());
    }

    public function test_the_form_of_a_new_row_can_be_shown_in_a_modal(): void
    {
        $data = $this->modal();

        $this->assertSame(['New article', 'Create article', 'lg'], [$data['title'], $data['submit'], $data['size']]);
        $this->assertStringContainsString('data-field="title"', $data['html']);
        $this->assertStringNotContainsString('<html', $data['html']);
        $this->assertSame('', $data['schema']['record']);
        $this->assertStringEndsWith('/desk/articles/create', $data['schema']['submit']);
    }

    public function test_a_row_can_be_changed_in_a_modal(): void
    {
        $data = $this->modal('1');

        $this->assertSame(['First steps', 'Save changes'], [$data['title'], $data['submit']]);
        $this->assertStringContainsString('value="First steps"', $data['html']);
        $this->assertStringEndsWith('/desk/articles/record/1', $data['schema']['submit']);

        $versions = $data['schema']['versions'];
        $this->update(1, ['title' => 'Theirs']);
        $this->assertSame(409, $this->update(1, ['title' => 'Mine'], $versions)['status']);
    }

    public function test_a_modal_asks_for_the_same_abilities_as_the_page(): void
    {
        $this->guard->define('articles.create', static fn(object $user): bool => false);
        $this->guard->define('articles.update', static fn(object $user, ?Article $article = null): bool => false);

        $this->assertSame(403, $this->statusOf(fn() => $this->modal()));
        $this->assertSame(403, $this->controller()->edit($this->request(['modal' => '1']), 'articles', '1')->getStatusCode());
    }

    public function test_the_saved_row_is_named_so_that_the_grid_can_point_at_it(): void
    {
        $this->assertSame('5', $this->store(['title' => 'A new one'])['key']);
    }

    public function test_a_form_opens_in_a_modal_only_when_it_says_so(): void
    {
        $this->assertNull((new Form())->getModal());
        $this->assertSame('sm', (new Form())->modal()->getModal());
        $this->assertSame('xl', (new Form())->modal('xl')->getModal());

        $this->expectException(\InvalidArgumentException::class);
        (new Form())->modal('huge');
    }

    public function test_a_section_without_fields_to_show_leaves_nothing_behind(): void
    {
        $section = Section::make('<Access>')->description('Who & why')->fields([TextField::make('title')]);

        $this->assertSame('', $section->html([], true));
        $this->assertStringContainsString('<h2>&lt;Access&gt;</h2><p>Who &amp; why</p>', $section->html(['title' => ''], true));
    }

    public function test_the_rows_of_a_filter_are_counted(): void
    {
        $controller = new GridController($this->container->get(DeskManager::class), $this->container->get(Access::class));
        $data = json_decode((string) $controller->count($this->request(['filter' => 'status:active']), 'articles')->getBody(), true);

        $this->assertSame(2, $data['count']);
    }

    /**
     * @return array<string, mixed>
     */
    private function modal(string $key = ''): array
    {
        $request = $this->request(['modal' => '1']);
        $answer = $key === '' ? $this->controller()->create($request, 'articles') : $this->controller()->edit($request, 'articles', $key);

        return json_decode((string) $answer->getBody(), true);
    }

    private function controller(): RecordController
    {
        return new RecordController($this->container->get(DeskManager::class), $this->container->get(Access::class));
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $body
     */
    private function request(array $query = [], array $body = []): Request
    {
        return new Request($query, [], [], [], [], [], (string) json_encode($body));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function store(array $values): array
    {
        return $this->decode($this->controller()->store($this->request([], ['values' => $values]), 'articles'));
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string>|null $versions
     * @return array<string, mixed>
     */
    private function update(int $key, array $values, ?array $versions = null, bool $force = false): array
    {
        $body = ['values' => $values, 'versions' => $versions ?? ($key < 5 ? $this->versions($key) : []), 'force' => $force];

        return $this->decode($this->controller()->update($this->request([], $body), 'articles', (string) $key));
    }

    /**
     * @return array<string, mixed>
     */
    private function act(string $action, int $key): array
    {
        return $this->decode($this->controller()->run($this->request([], ['name' => $action]), 'articles', (string) $key));
    }

    /**
     * @return list<array<string, string>>
     */
    private function choices(string $name, string $search = ''): array
    {
        return $this->decode($this->controller()->choices($this->request(['name' => $name, 'search' => $search]), 'articles'))['choices'];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(\Phaseolies\Http\Response\JsonResponse $response): array
    {
        return json_decode((string) $response->getBody(), true) + ['status' => $response->getStatusCode()];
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

    /**
     * @return array<string, string>
     */
    private function versions(int $key): array
    {
        return (new FormWriter((new ArticleResource())->getForm()))->versions($this->article($key));
    }

    private function article(int $key): Article
    {
        return Article::query()->where('id', $key)->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $key): array
    {
        return $this->pdo->query("SELECT * FROM articles WHERE id = {$key}")->fetch(\PDO::FETCH_ASSOC);
    }

    /**
     * @return list<int>
     */
    private function labels(int $key): array
    {
        return array_map(intval(...), $this->pdo->query("SELECT label_id FROM article_label WHERE article_id = {$key} ORDER BY label_id")->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function total(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn();
    }
}
