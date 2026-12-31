<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Draft;
use Doppar\Desk\Form\DraftStore;
use Doppar\Desk\Form\Fields\DateField;
use Doppar\Desk\Form\Fields\HiddenField;
use Doppar\Desk\Form\Fields\ImageField;
use Doppar\Desk\Form\Fields\KeyValueField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\RepeaterField;
use Doppar\Desk\Form\Fields\RichTextField;
use Doppar\Desk\Form\Fields\SelectField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\Review;
use Doppar\Desk\Form\Section;
use Doppar\Desk\Form\Step;
use Doppar\Desk\Http\DraftController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Related\RelatedGrid;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Texts;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\AuthorResource;
use Doppar\Desk\Tests\Support\LabelResource;
use Doppar\Desk\Tests\Support\PlannedResource;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Support\Facades\Storage;
use Phaseolies\Support\File;
use PHPUnit\Framework\Attributes\DataProvider;

final class StepTest extends TestCase
{
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private DeskManager $desk;

    protected function setUp(): void
    {
        parent::setUp();

        AuthorResource::$related = [];
        PlannedResource::$form = self::steps(...);
        $this->desk = $this->container->get(DeskManager::class)
            ->resources([PlannedResource::class, ArticleResource::class, AuthorResource::class, LabelResource::class]);
    }

    protected function tearDown(): void
    {
        PlannedResource::$form = null;
        AuthorResource::$related = [];

        foreach (['local' => 'desk-uploads', 'public' => 'pictures'] as $disk => $folder) {
            array_map(unlink(...), glob(Storage::disk($disk)->storageBasePath() . "/{$folder}/*") ?: []);
        }

        parent::tearDown();
    }

    public function test_the_steps_hold_every_field_of_the_form(): void
    {
        $form = self::steps(new Form());

        $this->assertSame(['title', 'status', 'views', 'author'], array_keys($form->getFields()));
        $this->assertSame(['Details', 'Numbers', 'Writer'], array_map(static fn(Step $step): string => $step->getTitle(), $form->getSteps()));
        $this->assertSame(['title', 'status'], $form->getSteps()[0]->getNames());
        $this->assertSame($form->getSections()[0], $form->getSteps()[0]->getSections()[0]);
        $this->assertSame([], $form->sections([Section::make('Whole')->fields([TextField::make('title')])])->getSteps());
        $this->assertSame(['title'], array_keys($form->getFields()));
    }

    public function test_a_step_can_only_depend_on_an_earlier_one(): void
    {
        $this->expectExceptionMessage('The step "Numbers" depends on "status", which is not in a step before it.');

        (new Form())->steps([Step::make('Numbers')->when('status', 1)->fields([NumberField::make('views')]), Step::make('Details')->fields([SelectField::make('status')])]);
    }

    public function test_the_html_has_a_button_and_a_panel_for_every_step(): void
    {
        $new = $this->modal('create')['html'];

        $this->assertSame(['0', '1', '2', 'review'], $this->all('/data-dk-step="(\w+)"/', $new));
        $this->assertSame(['0', '1', '2', 'review'], $this->all('/data-dk-panel="(\w+)"/', $new));
        $this->assertSame(1, substr_count($new, 'aria-current="step"'));
        $this->assertStringContainsString('data-whens="[{&quot;field&quot;:&quot;status&quot;,&quot;values&quot;:[&quot;1&quot;]}]"', $new);

        $old = $this->modal('edit', '1')['html'];
        $this->assertSame(['0', '1', '2'], $this->all('/data-dk-step="(\w+)"/', $old));
        $this->assertStringContainsString('value="First steps"', $old);
    }

    public function test_a_step_without_fields_for_this_row_is_left_out(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->steps([
            Step::make('First')->fields([TextField::make('title')->onlyOnCreate()]),
            Step::make('Second')->fields([NumberField::make('views')]),
        ]);

        $this->assertSame(['0', '1'], $this->all('/data-dk-step="(\w+)"/', $this->modal('create')['html']));
        $old = $this->modal('edit', '1')['html'];
        $this->assertSame(['1'], $this->all('/data-dk-step="(\w+)"/', $old));
        $this->assertStringContainsString('data-dk-panel="1">', $old);
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $wrong
     */
    #[DataProvider('checks')]
    public function test_a_step_is_checked_on_its_own(string $step, array $values, array $wrong): void
    {
        $response = $this->check($step, $values);

        $this->assertSame($wrong === [] ? 200 : 422, $response->getStatusCode());
        $this->assertSame($wrong, array_keys($this->read($response)['errors'] ?? []));
        $this->assertSame(4, $this->total());
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: list<string>}>
     */
    public static function checks(): array
    {
        return [
            'right' => ['0', ['title' => 'A new one', 'status' => '1'], []],
            'empty' => ['0', ['title' => '', 'status' => '1'], ['title']],
            'taken' => ['0', ['title' => 'First steps', 'status' => '0'], ['title']],
            'not the errors of a later step' => ['0', ['title' => 'A new one', 'status' => '1', 'views' => '-4'], []],
            'not the errors of an earlier step' => ['2', ['title' => '', 'author' => ['1']], []],
            'a step that shows' => ['1', ['title' => 'A new one', 'status' => '1', 'views' => '-4'], ['views']],
            'a step that does not show' => ['1', ['title' => 'A new one', 'status' => '0', 'views' => '-4'], []],
            'everything' => ['review', ['title' => '', 'status' => '1', 'views' => '-4'], ['title', 'views']],
        ];
    }

    public function test_only_steps_that_exist_can_be_checked_by_those_who_may_create(): void
    {
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->check('9', [])));
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->check('', [])));

        $this->guard->define('planned.create', static fn(): bool => false);
        $this->assertSame(403, $this->statusOf(fn(): Response => $this->check('0', ['title' => 'A new one'])));
        $this->assertSame(403, $this->statusOf(fn(): Response => $this->keep(['title' => 'A new one'])));
    }

    public function test_the_review_shows_what_will_be_saved(): void
    {
        $html = $this->read($this->check('review', ['title' => '<b>New</b>', 'status' => '1', 'views' => '1200', 'author' => ['2']]))['html'];

        $this->assertStringContainsString('&lt;b&gt;New&lt;/b&gt;', $html);
        $this->assertStringContainsString('Active', $html);
        $this->assertStringContainsString('1,200', $html);
        $this->assertStringContainsString('Grace Hopper', $html);
        $this->assertSame(['0', '1', '2'], $this->all('/data-dk-to="(\w+)"/', $html));

        $html = $this->read($this->check('review', ['title' => 'New', 'status' => '0']))['html'];
        $this->assertSame(['0', '2'], $this->all('/data-dk-to="(\w+)"/', $html));
        $this->assertStringContainsString('<span class="dk-empty">—</span>', $html);
    }

    public function test_the_review_never_shows_a_password_or_a_hidden_value(): void
    {
        $form = (new Form())->steps([Step::make('Account')->fields([PasswordField::make('password'), HiddenField::make('token')])]);
        $html = (new Review($form))->html(['password' => 'open-sesame', 'token' => 'abc123']);

        $this->assertStringNotContainsString('open-sesame', $html);
        $this->assertStringNotContainsString('abc123', $html);
        $this->assertStringContainsString('••••••••', $html);
    }

    public function test_a_step_that_does_not_show_is_not_saved(): void
    {
        $answer = $this->create(['title' => 'Quiet', 'status' => '0', 'views' => '12']);
        $this->assertNull($this->article($answer['key'])->views);

        $answer = $this->create(['title' => 'Loud', 'status' => '1', 'views' => '12']);
        $this->assertEquals(12, $this->article($answer['key'])->views);
    }

    public function test_a_section_can_depend_on_a_field(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->sections([
            Section::make('Main')->fields([TextField::make('title'), SelectField::make('status')->options([1 => 'Active', 0 => 'Draft'])]),
            Section::make('Numbers')->when('status', 1)->fields([NumberField::make('views')->required()]),
        ]);

        $this->assertEquals(0, $this->article($this->create(['title' => 'One', 'status' => '0'])['key'])->status);
        $this->assertArrayHasKey('views', $this->create(['title' => 'Two', 'status' => '1'])['errors']);
    }

    public function test_an_unfinished_form_is_kept_for_the_person_who_started_it(): void
    {
        $this->assertSame(['saved' => '', 'step' => ''], $this->modal('create')['schema']['draft']);
        $this->assertTrue($this->read($this->keep(['title' => 'Half', 'status' => '1', 'author' => ['2']], '2'))['kept']);

        $started = $this->modal('create');
        $this->assertSame('2', $started['schema']['draft']['step']);
        $this->assertNotSame('', $started['schema']['draft']['saved']);
        $this->assertStringContainsString('value="Half"', $started['html']);
        $this->assertStringContainsString('Grace Hopper', $started['html']);

        $this->keep(['title' => 'Half done'], '1');
        $this->assertStringContainsString('value="Half done"', $this->modal('create')['html']);
        $this->assertSame(1, $this->drafts());

        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 8]);
        $this->assertStringNotContainsString('Half', $this->modal('create')['html']);
    }

    public function test_a_draft_goes_away_when_the_row_is_created_or_somebody_starts_over(): void
    {
        $this->keep(['title' => 'Half']);
        $this->assertArrayHasKey('errors', $this->create(['title' => '']));
        $this->assertSame(1, $this->drafts());

        $this->create(['title' => 'Whole', 'status' => '0']);
        $this->assertSame(0, $this->drafts());

        $this->keep(['title' => 'Half']);
        (new DraftController($this->desk, $this->access()))->destroy('planned', new DraftStore());
        $this->assertSame(0, $this->drafts());
    }

    public function test_a_form_that_is_empty_again_leaves_no_draft(): void
    {
        $this->keep(['title' => 'Half', 'status' => '0', 'views' => '', 'author' => []]);
        $this->assertFalse($this->read($this->keep(['title' => '', 'status' => '0', 'views' => '', 'author' => []]))['kept']);
        $this->assertSame(0, $this->drafts());
    }

    public function test_drafts_can_be_switched_on_and_off(): void
    {
        $this->assertArrayNotHasKey('draft', array_filter($this->modal('create', slug: 'articles')['schema'], static fn(mixed $value): bool => $value !== null));
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->keep(['title' => 'Half'], slug: 'articles')));

        PlannedResource::$form = static fn(Form $form): Form => self::steps($form)->drafts(false);
        $this->assertNull($this->modal('create')['schema']['draft']);
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->keep(['title' => 'Half'])));

        PlannedResource::$form = static fn(Form $form): Form => $form->fields([TextField::make('title')])->drafts();
        $this->keep(['title' => 'Half']);
        $this->assertStringContainsString('value="Half"', $this->modal('create')['html']);
    }

    public function test_the_form_works_before_the_migration_has_run(): void
    {
        $this->pdo->exec('DROP TABLE desk_drafts');

        $this->assertNull($this->modal('create')['schema']['draft']);
        $this->assertSame('5', $this->create(['title' => 'Whole', 'status' => '0'])['key']);
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->keep(['title' => 'Half'])));
    }

    public function test_an_old_draft_is_forgotten(): void
    {
        $this->keep(['title' => 'Half']);
        $this->pdo->exec("UPDATE desk_drafts SET updated_at = '" . date('Y-m-d H:i:s', time() - 31 * 86400) . "'");

        $this->assertSame('', $this->modal('create')['schema']['draft']['saved']);
        $this->assertStringNotContainsString('Half', $this->modal('create')['html']);
    }

    public function test_a_draft_holds_no_password_and_no_locked_value(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->steps([
            Step::make('All')->fields([TextField::make('title'), PasswordField::make('views'), TextField::make('status')->locked()->default('1')]),
        ]);

        $this->keep(['title' => 'Half', 'views' => 'open-sesame', 'status' => '9', 'other' => 'x']);

        $this->assertSame('{"title":"Half"}', $this->pdo->query('SELECT content FROM desk_drafts')->fetchColumn());
    }

    public function test_every_kind_of_value_comes_back_the_same(): void
    {
        $form = (new Form())->steps([Step::make('All')->fields([
            RepeaterField::make('rows')->fields([TextField::make('name'), NumberField::make('size')]),
            KeyValueField::make('pairs'),
            DateField::make('day')->withTime(),
            RichTextField::make('text'),
        ])]);
        $draft = Draft::from($form, [
            'rows' => [['name' => 'A "quoted" one', 'size' => '3'], ['name' => 'বাংলা', 'size' => '']],
            'pairs' => [['colour', 'red'], ['size', '4']],
            'day' => '2026-12-31 10:30',
            'text' => '<p>Hello <strong>you</strong></p>',
        ], '0');

        $this->assertSame($draft->values, $draft->fill($form, []));
        $this->assertStringContainsString('বাংলা', $draft->values['rows']);
    }

    public function test_a_file_waits_with_the_draft(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->steps([Step::make('All')->fields([ImageField::make('title')->directory('pictures')])]);
        $token = $this->upload();
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->file($token)));

        $this->keep(['title' => $token]);
        $path = (string) Uploads::find($token);
        clearstatcache();
        $this->assertGreaterThan(time() + 86400, filemtime($path));
        $this->assertSame(200, $this->statusOf(fn(): Response => $this->file($token)));
        $this->assertStringContainsString($token, $this->modal('create')['html']);

        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 8]);
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->file($token)));
        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 7]);

        unlink($path);
        $this->assertStringNotContainsString($token, $this->modal('create')['html']);
    }

    public function test_a_picture_in_a_text_waits_with_the_draft(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->steps([Step::make('All')->fields([RichTextField::make('title')->images('pictures')])]);
        $token = $this->upload();
        $this->keep(['title' => "<p><img src=\"{$token}\" alt=\"\"></p>"]);

        $this->assertSame(200, $this->statusOf(fn(): Response => $this->file($token)));
        $this->assertSame(404, $this->statusOf(fn(): Response => $this->file(substr($token, 0, -4))));
    }

    public function test_a_related_row_has_a_draft_for_each_parent_without_the_parent_field(): void
    {
        AuthorResource::$related = [RelatedGrid::make('articles')->resource(PlannedResource::class)];
        $form = $this->modal('create', slug: 'authors:1:articles');

        $this->assertSame(['0', '1', 'review'], $this->all('/data-dk-step="(\w+)"/', $form['html']));

        $this->keep(['title' => 'For Ada'], slug: 'authors:1:articles');
        $this->assertStringContainsString('For Ada', $this->modal('create', slug: 'authors:1:articles')['html']);
        $this->assertStringNotContainsString('For Ada', $this->modal('create', slug: 'authors:2:articles')['html']);
        $this->assertStringNotContainsString('For Ada', $this->modal('create')['html']);
    }

    public function test_a_copy_is_checked_step_by_step_and_keeps_no_draft(): void
    {
        $this->keep(['title' => 'Half']);
        $started = $this->modal('duplicate', '1');

        $this->assertNull($started['schema']['draft']);
        $this->assertSame('1', $started['schema']['original']);
        $this->assertSame(200, $this->check('0', ['title' => 'First steps (copy)', 'status' => '1'], '1')->getStatusCode());

        $request = $this->request(['values' => ['title' => 'First steps (copy)', 'status' => '1']]);
        (new RecordController($this->desk, $this->access()))->storeCopy($request, 'planned', '1');
        $this->assertSame([5, 1], [$this->total(), $this->drafts()]);
    }

    public function test_the_titles_of_steps_can_be_translated(): void
    {
        PlannedResource::$form = static fn(Form $form): Form => $form->steps([
            Step::make('Papers')->description('What we need to see.')->sections([Section::make('Passport')->fields([TextField::make('title')])]),
        ]);
        $desk = (new DeskManager($this->access()))->resources([PlannedResource::class]);
        $missing = app(Languages::class)->missing('fr', static fn() => (new Texts($desk))->read());

        $this->assertSame([], array_diff(['Papers', 'What we need to see.', 'Passport'], $missing));
    }

    private static function steps(Form $form): Form
    {
        return $form->steps([
            Step::make('Details')->icon('file')->description('What it is about.')->fields([
                TextField::make('title')->required()->rules('min:3')->max(60)->unique(),
                SelectField::make('status')->options([1 => 'Active', 0 => 'Draft'])->required()->default(0),
            ]),
            Step::make('Numbers')->when('status', 1)->fields([NumberField::make('views')->between(0)]),
            Step::make('Writer')->fields([RelationField::make('author')]),
        ])->review();
    }

    private function access(): Access
    {
        return $this->container->get(Access::class);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(array $body = [], string $query = ''): Request
    {
        parse_str($query, $asked);

        return new Request($asked, [], [], [], [], [], (string) json_encode($body));
    }

    /**
     * @return array<string, mixed>
     */
    private function modal(string $action, string $key = '', string $slug = 'planned'): array
    {
        $arguments = $key === '' ? [$slug] : [$slug, $key];

        return $this->read((new RecordController($this->desk, $this->access()))->{$action}($this->request(query: 'modal=1'), ...$arguments));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function check(string $step, array $values, string $original = ''): Response
    {
        return (new RecordController($this->desk, $this->access()))->check($this->request(['name' => $step, 'values' => $values, 'original' => $original]), 'planned');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function keep(array $values, string $step = '0', string $slug = 'planned'): Response
    {
        return (new DraftController($this->desk, $this->access()))->store($this->request(['values' => $values, 'step' => $step]), $slug, new DraftStore());
    }

    private function file(string $token): Response
    {
        return (new DraftController($this->desk, $this->access()))->file($this->request(query: 'v=' . rawurlencode($token)), 'planned');
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function create(array $values): array
    {
        return $this->read((new RecordController($this->desk, $this->access()))->store($this->request(['values' => $values]), 'planned'));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(Response $response): array
    {
        return json_decode((string) $response->getBody(), true);
    }

    private function statusOf(\Closure $call): int
    {
        try {
            return $call()->getStatusCode();
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }
    }

    /**
     * @return list<string>
     */
    private function all(string $pattern, string $html): array
    {
        preg_match_all($pattern, $html, $matches);

        return $matches[1];
    }

    private function article(int|string $key): Article
    {
        return (new Article())->newQuery()->where('id', $key)->first();
    }

    private function total(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn();
    }

    private function drafts(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM desk_drafts')->fetchColumn();
    }

    private function upload(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'desk');
        file_put_contents($path, base64_decode(self::PIXEL));

        try {
            return Uploads::keep(new File(['name' => 'Photo.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => 1]), 'png');
        } finally {
            unlink($path);
        }
    }
}
