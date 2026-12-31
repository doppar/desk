<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Console\MakePageCommand;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Fields\FileField;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Fields\TextField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\History\ActivityResource;
use Doppar\Desk\History\Change;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\Http\ButtonController;
use Doppar\Desk\Http\HistoryController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Http\WidgetController;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaUsage;
use Doppar\Desk\Page;
use Doppar\Desk\Pages\SettingStore;
use Doppar\Desk\Roles\Catalogue;
use Doppar\Desk\Search\Finder;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\ReportPage;
use Doppar\Desk\Tests\Support\SitePage;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Support\Encryption;
use PHPUnit\Framework\Attributes\DataProvider;

final class PageTest extends TestCase
{
    private DeskManager $desk;

    private ?string $usualKey = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usualKey = $_ENV['APP_KEY'] ?? null;
        $_ENV['APP_KEY'] = 'base64:' . base64_encode(str_repeat('k', 32));
        $this->container->singleton('crypt', Encryption::class);
        $this->guard->resolveUserUsing(static fn(): object => (object) ['id' => 7, 'name' => 'Sam Jones']);
        SitePage::$sent = [];
        $this->desk = (new DeskManager($this->container->get(Access::class)))->resources([ArticleResource::class])->pages([SitePage::class, ReportPage::class]);
        $this->container->instance(DeskManager::class, $this->desk);
        $this->container->instance(MediaLibrary::class, new MediaLibrary($this->desk, $this->container->get(Access::class)));
    }

    protected function tearDown(): void
    {
        $_ENV['APP_KEY'] = $this->usualKey;

        parent::tearDown();
    }

    public function test_a_page_gets_its_names_from_its_class(): void
    {
        $page = new ReportPage();

        $this->assertSame(['Report', 'report', null, 'How the articles do.'], [$page->label(), $page->slug(), $page->group(), $page->description()]);
        $this->assertFalse($page->hasForm());
        $this->assertTrue((new SitePage())->hasForm());
    }

    public function test_the_menu_mixes_pages_and_resources(): void
    {
        $menu = array_map(static fn(array $items): array => array_map(static fn(object $item): string => $item->label(), $items), $this->desk->menu());

        $this->assertSame(['Report', 'Articles'], array_values(array_intersect($menu[''], ['Report', 'Articles'])));
        $this->assertSame(['Site settings'], $menu['Shop']);

        $this->guard->define('report.view', static fn(object $user): bool => false);
        $this->assertSame(['site-settings'], array_keys($this->desk->visiblePages()));
    }

    #[DataProvider('takenAddresses')]
    public function test_an_address_is_used_once(Page $page, string $problem): void
    {
        $this->expectExceptionMessage($problem);

        (new DeskManager($this->container->get(Access::class)))->resources([ArticleResource::class])->pages([$page::class])->all();
    }

    /**
     * @return array<string, array{0: Page, 1: string}>
     */
    public static function takenAddresses(): array
    {
        return [
            'one of Desk' => [new class extends Page {
                protected ?string $label = 'Account';
            }, 'cannot use the address "account"'],
            'one of a resource' => [new class extends Page {
                protected ?string $label = 'Articles';
            }, 'both use the address "articles"'],
            'an empty one' => [new class extends Page {
                protected ?string $label = '!';
            }, 'cannot use the address ""'],
        ];
    }

    public function test_settings_have_defaults_before_anybody_saves_them(): void
    {
        $this->assertSame('My shop', SitePage::get('site_name'));
        $this->assertSame('Other', SitePage::get('site_name', 'Other'));
        $this->assertSame(20, SitePage::get('per_page'));
        $this->assertTrue(SitePage::get('is_open'));
        $this->assertSame([], SitePage::get('words'));
        $this->assertNull(SitePage::get('email'));
        $this->assertNull(SitePage::get('nothing'));
        $this->assertSame('none', SitePage::get('email', 'none'));
        $this->assertCount(11, SitePage::values());
    }

    public function test_settings_keep_the_type_of_their_field(): void
    {
        $answer = $this->save([
            'site_name' => 'Doppar "shop" ✓',
            'email' => 'hi@example.com',
            'per_page' => '50',
            'is_open' => '0',
            'color' => 'blue',
            'words' => ['one', 'two'],
            'hosts' => ['a.test', 'b.test'],
            'links' => [['Docs', 'https://example.com/a/b']],
            'hours' => [['day' => 'Monday', 'until' => '18']],
            'api_key' => 'top-secret-value',
        ]);

        $this->assertSame([200, 'Site settings saved.', 'Site settings'], [$answer['status'], $answer['message'], $answer['title']]);
        $this->assertSame([
            'site_name' => 'Doppar "shop" ✓',
            'email' => 'hi@example.com',
            'per_page' => 50,
            'is_open' => false,
            'color' => 'blue',
            'words' => ['one', 'two'],
            'hosts' => ['a.test', 'b.test'],
            'links' => ['Docs' => 'https://example.com/a/b'],
            'hours' => [['day' => 'Monday', 'until' => 18]],
            'api_key' => 'top-secret-value',
            'terms' => null,
        ], $this->sorted(SitePage::values()));
        $this->assertSame(1, $this->rows());
        $this->assertSame('', $answer['values']['api_key']);
        $this->assertStringNotContainsString('top-secret', (string) json_encode($answer));
    }

    public function test_a_second_save_changes_only_what_changed(): void
    {
        $this->save(['site_name' => 'First', 'words' => ['one'], 'per_page' => '30', 'hosts' => ['a.test']]);
        $answer = $this->save(['site_name' => 'Second', 'words' => []]);

        $this->assertSame(200, $answer['status']);
        $this->assertSame(['Second', [], 30, ['a.test']], [SitePage::get('site_name'), SitePage::get('words'), SitePage::get('per_page'), SitePage::get('hosts')]);
    }

    public function test_an_emptied_setting_falls_back_only_in_code(): void
    {
        $this->save(['per_page' => '']);

        $this->assertNull((new SitePage())->settings()->record()->per_page);
        $this->assertSame(20, SitePage::get('per_page'));
        $this->assertNull(SitePage::values()['per_page']);
    }

    public function test_wrong_values_are_refused(): void
    {
        $answer = $this->save(['site_name' => '', 'email' => 'nobody', 'color' => 'green', 'hours' => [['day' => '', 'until' => '']]]);

        $this->assertSame(422, $answer['status']);
        $this->assertSame(['site_name', 'email', 'color', 'hours'], array_keys($answer['errors']));
        $this->assertSame(0, $this->rows());
    }

    public function test_secrets_are_encrypted_and_survive_other_changes(): void
    {
        $this->save(['api_key' => 'top-secret-value']);
        $stored = $this->row();
        $this->assertStringNotContainsString('top-secret', $stored['content'] . $stored['secrets']);

        $this->save(['site_name' => 'Next', 'api_key' => '']);
        $this->assertSame($stored['secrets'], $this->row()['secrets']);
        $this->assertSame('top-secret-value', SitePage::get('api_key'));

        $source = (new SitePage())->settings();
        $html = implode('', array_map(static fn(object $section): string => $section->html(['api_key' => ''], false), $source->mask($source->getForm(), $source->record())->getSections()));
        $this->assertStringContainsString('placeholder="••••••••"', $html);

        $_ENV['APP_KEY'] = 'base64:' . base64_encode(str_repeat('x', 32));
        $this->assertSame('Next', SitePage::get('site_name'));
        $this->assertNull(SitePage::get('api_key'));
        $this->save(['site_name' => 'Later']);
        $this->assertSame($stored['secrets'], $this->row()['secrets']);
    }

    public function test_two_people_saving_at_once_keep_both_changes(): void
    {
        $this->save(['site_name' => 'Start']);
        $mine = (new SitePage())->settings()->record();
        $this->save(['email' => 'them@example.com']);
        $mine->site_name = 'Mine';
        $mine->save();

        $this->assertSame(['Mine', 'them@example.com'], [SitePage::get('site_name'), SitePage::get('email')]);

        $answer = $this->save(['site_name' => 'Old view'], ['site_name' => 'aaaaaaaaaaaaaaaa']);
        $this->assertSame(409, $answer['status']);
        $this->assertSame(200, $this->save(['site_name' => 'Old view'], ['site_name' => 'aaaaaaaaaaaaaaaa'], true)['status']);
    }

    public function test_settings_have_a_history_that_can_be_undone(): void
    {
        $this->save(['site_name' => 'First', 'is_open' => '0', 'api_key' => 'top-secret-value']);
        $this->save(['site_name' => 'Second']);

        $this->assertSame([
            ['updated', '', ['site_name' => ['from' => 'My shop', 'to' => 'First'], 'is_open' => ['from' => '1', 'to' => '0'], 'api_key' => ['secret' => true]]],
            ['updated', '', ['site_name' => ['from' => 'First', 'to' => 'Second']]],
        ], $this->changesOf('site-settings', 'site-settings'));

        $history = new HistoryController($this->desk, $this->container->get(Access::class), $this->container->get(ChangeLog::class));
        $html = $this->decode($history->show($this->request(), 'site-settings', 'site-settings'))['html'];
        $this->assertStringContainsString('changed this page', $html);
        $this->assertStringContainsString('Site name', $html);
        $this->assertStringNotContainsString('top-secret', $html);

        $first = (int) (new Change())->newQuery()->orderBy('id')->first()?->id;
        $answer = $this->decode($history->undo($this->request(['change' => $first, 'scope' => 'row']), 'site-settings', 'site-settings'));
        $this->assertSame([200, 'Site name and Is open put back.'], [$answer['status'], $answer['message']]);
        $this->assertSame(['My shop', true, 'top-secret-value'], [SitePage::get('site_name'), SitePage::get('is_open'), SitePage::get('api_key')]);
    }

    public function test_the_activity_page_shows_changes_of_settings(): void
    {
        $this->save(['site_name' => 'First']);
        $activity = new ActivityResource();
        $changes = array_values($activity->query()->get()->all());
        $activity->prepare($changes);
        $columns = $activity->getGrid()->getColumns();

        $this->assertCount(1, $changes);
        $this->assertSame('Site settings', $activity->titleOf($changes[0]));
        $this->assertStringContainsString('Site name', $columns['changes']->html($changes[0]));
        $this->assertStringContainsString('/desk/site-settings/record/site-settings', $columns['title']->html($changes[0]));
    }

    public function test_guard_decides_who_may_save(): void
    {
        $this->guard->define('site-settings.update', static fn(object $user): bool => false);
        $this->assertSame(403, $this->statusOf(fn() => $this->save(['site_name' => 'No'])));
        $this->assertSame(403, $this->statusOf(fn() => $this->button('break')));

        $this->guard->define('site-settings.view', static fn(object $user): bool => false);
        $this->assertSame(403, $this->statusOf(fn() => $this->button('count')));
        $this->assertSame(403, $this->statusOf(fn() => $this->records()->choices($this->request(), 'site-settings')));
        $this->assertSame('My shop', SitePage::get('site_name'));
    }

    public function test_settings_are_not_rows(): void
    {
        $this->save(['site_name' => 'First']);

        $this->assertSame(403, $this->statusOf(fn() => $this->records()->create($this->request(), 'site-settings')), 'create');
        $this->assertSame(404, $this->statusOf(fn() => $this->records()->update($this->request(), 'site-settings', 'other')));
        $this->assertSame(404, $this->statusOf(fn() => $this->records()->update($this->request(), 'report', 'report')));
        $this->assertNull($this->desk->find('report'));
    }

    public function test_roles_list_what_a_page_offers(): void
    {
        $entries = array_column((new Catalogue($this->desk))->entries(), 'abilities', 'slug');

        $this->assertSame([
            'view' => 'View', 'update' => 'Edit', 'history' => 'See history', 'undo' => 'Undo changes',
            'clear' => 'Clear the cache', 'sendtest' => 'Send test', 'count' => 'Count', 'secret' => 'Secret', 'help' => 'Help',
        ], $entries['site-settings']);
        $this->assertSame(['view' => 'View'], $entries['report']);
    }

    public function test_quick_search_goes_to_pages(): void
    {
        $finder = new Finder($this->desk, $this->container->get(Access::class), $this->container->get(MediaLibrary::class));
        $places = array_column($finder->places(), 'url', 'title');

        $this->assertSame('/desk/site-settings', $places['Site settings']);
        $this->assertSame('/desk/report', $places['Report']);
    }

    public function test_a_button_runs(): void
    {
        $this->assertSame([200, 'Clear the cache: done.'], array_values($this->pick($this->button('clear'), 'status', 'message')));
        $this->assertSame([[]], SitePage::$sent);
        $this->assertSame('There are 4.', $this->button('count')['message']);
        $this->assertSame([422, 'It does not work.'], array_values($this->pick($this->button('break'), 'status', 'message')));
        $this->assertSame(403, $this->statusOf(fn() => $this->button('secret')));
        $this->assertSame(404, $this->statusOf(fn() => $this->button('nothing')));
    }

    public function test_a_button_asks_for_values_first(): void
    {
        $form = $this->decode($this->buttons()->show('site-settings', 'sendtest'));
        $this->assertStringContainsString('data-field="to"', $form['html']);
        $this->assertSame(['/desk/site-settings:sendtest', '/desk/site-settings/button/sendtest'], [$form['schema']['url'], $form['schema']['submit']]);

        $answer = $this->button('sendtest', ['to' => 'nobody', 'times' => '2']);
        $this->assertSame([422, ['to']], [$answer['status'], array_keys($answer['errors'])]);
        $this->assertSame([], SitePage::$sent);

        $this->assertSame('The message is on its way.', $this->button('sendtest', ['to' => 'sam@example.com', 'times' => '2', 'is_urgent' => '1'])['message']);
        $this->assertSame([['to' => 'sam@example.com', 'times' => 2, 'is_urgent' => true, 'note' => null]], SitePage::$sent);
        $this->assertSame(0, $this->rows());
    }

    public function test_cards_of_a_page_need_only_the_page(): void
    {
        $board = $this->desk->pageBoard(new ReportPage());
        $this->assertSame(['articles', 'servers'], array_keys($board->visible()));

        $this->guard->define('articles.view', static fn(object $user): bool => false);
        $this->assertSame(['servers'], array_keys($board->visible()));
        $this->assertSame([], $this->desk->grids(new ReportPage()));

        $widgets = new WidgetController($this->desk, $this->container->get(Access::class));
        $this->assertSame(404, $widgets->ofPage($this->request(), 'report', 'articles')->getStatusCode());

        $this->guard->define('report.view', static fn(object $user): bool => false);
        $this->assertSame([], array_keys($board->visible()));
        $this->assertSame(403, $this->statusOf(fn() => $widgets->ofPage($this->request(), 'report', 'servers')));
    }

    public function test_a_page_shows_several_grids_of_one_resource(): void
    {
        $grids = $this->desk->grids(new ReportPage());

        $this->assertSame(['article', 'popular-ones'], array_keys($grids));
        $this->assertSame(['views:>100', '-views'], [$grids['popular-ones']['grid']->getFilter(), $grids['popular-ones']['grid']->getSort()]);
        $this->assertSame([2], $this->ids($grids['popular-ones']['grid']->getFilter()));
    }

    #[DataProvider('impossibleFields')]
    public function test_fields_without_a_place_are_explained(\Closure $field, string $problem): void
    {
        $page = new class extends Page {
            public static ?\Closure $field = null;

            public function form(Form $form): Form
            {
                return $form->fields([(self::$field)()]);
            }
        };
        $page::$field = $field;
        $this->expectExceptionMessage($problem);

        $page->settings()->getForm();
    }

    /**
     * @return array<string, array{0: \Closure, 1: string}>
     */
    public static function impossibleFields(): array
    {
        return [
            'a relation' => [static fn(): RelationField => RelationField::make('author'), 'Use a SelectField with options instead.'],
            'a unique one' => [static fn(): TextField => TextField::make('name')->unique(), 'cannot be unique'],
        ];
    }

    public function test_the_library_knows_which_settings_use_a_file(): void
    {
        $record = (new SitePage())->settings()->record();
        $record->terms = 'terms/a b.pdf';
        $record->save();
        $field = (new SitePage())->settings()->getForm()->getFields()['terms'];
        $this->assertInstanceOf(FileField::class, $field);
        $media = new Media(['id' => 5, 'disk' => $field->getDisk(), 'path' => 'terms/a b.pdf']);
        $usage = (new MediaUsage($this->desk, $this->container->get(Access::class)))->of($media);

        $this->assertSame(['total' => 1, 'rows' => [['resource' => 'Page', 'title' => 'Site settings', 'url' => '/desk/site-settings']]], $usage);
        $this->assertCount(1, (new MediaUsage($this->desk, $this->container->get(Access::class)))->used([$media]));
    }

    public function test_an_application_works_before_the_migration_ran(): void
    {
        $this->pdo->exec('DROP TABLE desk_settings');

        $this->assertSame('My shop', SitePage::get('site_name'));
        $this->assertFalse((new SettingStore())->isReady());
    }

    public function test_a_command_writes_a_page(): void
    {
        $this->assertSame(['SalesReportPage', 'SalesReportPage', 'SalesReportPage', null, null], array_map(
            MakePageCommand::className(...),
            ['SalesReport', 'sales-report', 'SalesReportPage', '', '9']
        ));

        foreach ([true, false] as $isSettings) {
            $file = tempnam(sys_get_temp_dir(), 'desk');
            file_put_contents($file, MakePageCommand::write('SalesReportPage', $isSettings));
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $status);
            unlink($file);
            $this->assertSame(0, $status, implode("\n", $output));
        }
    }

    private function records(): RecordController
    {
        return new RecordController($this->desk, $this->container->get(Access::class));
    }

    private function buttons(): ButtonController
    {
        return new ButtonController($this->desk, $this->container->get(Access::class));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function button(string $name, array $values = []): array
    {
        return $this->decode($this->buttons()->run($this->request(['values' => $values]), 'site-settings', $name));
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $versions
     * @return array<string, mixed>
     */
    private function save(array $values, array $versions = [], bool $force = false): array
    {
        return $this->decode($this->records()->update(
            $this->request(['values' => $values, 'versions' => $versions, 'force' => $force]),
            'site-settings',
            'site-settings'
        ));
    }

    private function rows(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM desk_settings')->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return $this->pdo->query('SELECT * FROM desk_settings')->fetch(\PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function sorted(array $values): array
    {
        return array_replace((new SitePage())->settings()->getForm()->getFields(), $values);
    }

    /**
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    private function pick(array $answer, string ...$names): array
    {
        return array_replace(array_flip($names), array_intersect_key($answer, array_flip($names)));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(array $body = []): Request
    {
        return new Request([], [], [], [], [], [], (string) json_encode($body));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(JsonResponse $response): array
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
}
