<?php

namespace Doppar\Desk\Tests;

use Doppar\Compass\CompassManager;
use Doppar\Compass\Search\SearchRequest;
use Doppar\Desk\Account\InvalidInput;
use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\Console\LearnCommand;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Draft;
use Doppar\Desk\Form\DraftStore;
use Doppar\Desk\Form\Duplicator;
use Doppar\Desk\Form\Fields\RelationField;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\History\Change;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\Meaning\Ledger;
use Doppar\Desk\Meaning\Meaning;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Pages\Answers;
use Doppar\Desk\Pages\ButtonResource;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Search\Finder;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Teams\ForgetMembers;
use Doppar\Desk\Teams\Invitation;
use Doppar\Desk\Teams\Invitations;
use Doppar\Desk\Teams\Members;
use Doppar\Desk\Teams\Membership;
use Doppar\Desk\Teams\Switcher;
use Doppar\Desk\Teams\TeamAssignment;
use Doppar\Desk\Teams\Teams;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\Company;
use Doppar\Desk\Tests\Support\Country;
use Doppar\Desk\Tests\Support\CountryResource;
use Doppar\Desk\Tests\Support\FakeEngine;
use Doppar\Desk\Tests\Support\FoundProjectResource;
use Doppar\Desk\Tests\Support\Member;
use Doppar\Desk\Tests\Support\Project;
use Doppar\Desk\Tests\Support\ProjectResource;
use Doppar\Desk\Tests\Support\SimpleEngine;
use Doppar\Desk\Tests\Support\SitePage;
use Doppar\Desk\Tests\Support\Task;
use Doppar\Desk\Tests\Support\TaskResource;
use Doppar\Desk\Views\ViewStore;
use Phaseolies\Cache\CacheStore;
use Phaseolies\Cache\RateLimiter;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Support\Mail\Contracts\MailInterface;
use Phaseolies\Support\Mail\MailService;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

class TeamTest extends TestCase
{
    private ?object $actor = null;

    private DeskManager $desk;

    protected function settings(): array
    {
        return [
            'hashing' => ['driver' => 'bcrypt', 'bcrypt' => ['rounds' => 4]],
            'auth' => ['default' => 'web', 'actors' => ['web' => ['model' => Member::class, 'session_key' => 'user_id']]],
            'mail' => ['from' => ['address' => 'desk@example.com', 'name' => 'Example']],
            'compass' => ['driver' => 'fake'],
            'desk' => ['teams' => ['entity' => Company::class]],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        ProjectResource::$isOpen = false;
        $this->container->singleton('auth', static fn() => new class {
            public function check(): bool
            {
                return false;
            }
        });
        $this->container->instance(RateLimiter::class, new RateLimiter(new CacheStore(new ArrayAdapter())));
        $mail = (new MailService())->driver(new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void {}

            public function __toString(): string
            {
                return 'mailbox://';
            }
        });
        $this->container->instance('mail', $mail);
        $this->container->instance(MailInterface::class, $mail);
        $this->guard->resolveUserUsing(fn(): ?object => $this->actor);
        $this->desk = new DeskManager($this->access());
        $this->desk->resources([ProjectResource::class, TaskResource::class, CountryResource::class]);
        $this->container->instance(DeskManager::class, $this->desk);
        $this->container->instance(MediaLibrary::class, new MediaLibrary($this->desk, $this->access()));
        $this->actor = $this->person('ann');
        HookHandler::register(Member::class, ['after_deleted' => ForgetMembers::class]);
        HookHandler::register(Company::class, ['after_deleted' => ForgetMembers::class]);
        $this->open('acme');
    }

    protected function tearDown(): void
    {
        ProjectResource::$isOpen = false;
        parent::tearDown();
    }

    protected function createTables(): void
    {
        parent::createTables();

        $key = match ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'INTEGER PRIMARY KEY AUTO_INCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY',
        };

        foreach (['members', 'companies', 'countries', 'projects', 'project_partner', 'tasks'] as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS {$table}");
        }

        foreach ([
            "CREATE TABLE members (id {$key}, name VARCHAR(255), email VARCHAR(191) UNIQUE, password VARCHAR(255))",
            "CREATE TABLE companies (id {$key}, name VARCHAR(255), slug VARCHAR(191) UNIQUE)",
            "CREATE TABLE countries (id {$key}, name VARCHAR(255))",
            "CREATE TABLE projects (id {$key}, company_id INTEGER, country_id INTEGER, parent_id INTEGER, owner_id INTEGER, name VARCHAR(191), budget INTEGER, position INTEGER)",
            'CREATE TABLE project_partner (project_id INTEGER, partner_id INTEGER)',
            "CREATE TABLE tasks (id {$key}, project_id INTEGER, title VARCHAR(255))",
            "INSERT INTO members (name, email) VALUES ('ann', 'ann@example.com'), ('bob', 'bob@example.com'), ('cat', 'cat@example.com'), ('root', 'root@example.com')",
            "INSERT INTO companies (name, slug) VALUES ('Acme', 'acme'), ('Globex', 'globex')",
            "INSERT INTO countries (name) VALUES ('Peru'), ('Chad')",
            "INSERT INTO projects (company_id, country_id, parent_id, owner_id, name, budget, position) VALUES (1, 1, NULL, 1, 'Alpha', 10, 1), (1, 2, 3, 2, 'Beta', 20, 2), (2, 1, NULL, 2, 'SECRET one', 1000, 1), (2, 2, 3, 2, 'SECRET two', 2000, 2)",
            'INSERT INTO project_partner VALUES (1, 2), (1, 3), (4, 3)',
            "INSERT INTO tasks (project_id, title) VALUES (1, 'Draw'), (3, 'SECRET task'), (2, 'Paint')",
            "INSERT INTO desk_team_user (team_id, user_id) VALUES ('1', '1'), ('2', '2'), ('1', '3'), ('2', '3')",
        ] as $statement) {
            $this->pdo->exec($statement);
        }
    }

    public function test_a_grid_shows_only_the_rows_of_the_company_that_is_open(): void
    {
        $this->assertSame(['Alpha', 'Beta'], $this->names('projects'));
        $this->assertSame(['Draw', 'Paint'], $this->names('tasks'));
        $this->assertSame(['Peru', 'Chad'], $this->names('countries'));

        $this->open('globex');
        $this->assertSame(['SECRET one', 'SECRET two'], $this->names('projects'));
        $this->assertSame(['SECRET task'], $this->names('tasks'));
    }

    public function test_a_full_text_search_finds_only_the_rows_of_the_company_that_is_open(): void
    {
        $engine = new FakeEngine();
        $engine->keys = ['3', '2', '4', '1'];
        $this->container->instance(CompassManager::class, (new CompassManager())->extend('fake', static fn(): FakeEngine => $engine));
        $resource = new FoundProjectResource();
        $search = static fn(): array => array_map(intval(...), (new GridQuery($resource, $resource->getGrid(), 'one'))->keys(GridQuery::CLOSEST));

        $this->assertSame([2, 1], $search());
        $this->open('globex');
        $this->assertSame([3, 4], $search());
        $this->assertSame([['company_id', '1'], ['company_id', '2']], array_map(
            static fn(SearchRequest $request): array => [$request->filters[0]->field->name, (string) $request->filters[0]->value],
            $engine->asked
        ));
    }

    public function test_an_or_in_the_query_of_a_resource_cannot_step_over_the_limit(): void
    {
        ProjectResource::$isOpen = true;

        $this->assertSame(['Alpha', 'Beta'], $this->names('projects'));
        $this->assertNull($this->grid('projects')->find('3'));
    }

    public function test_a_row_of_another_company_cannot_be_opened_by_its_key(): void
    {
        $this->assertNotNull($this->grid('projects')->find('1'));
        $this->assertNull($this->grid('projects')->find('3'));
        $this->assertNull($this->grid('tasks')->find('2'));
        $this->assertNull($this->desk->find('projects:3:tasks'));
        $this->assertSame([], $this->grid('projects')->records([3, 4], []));
    }

    public function test_a_row_that_was_read_elsewhere_is_refused(): void
    {
        $other = Project::find(3);

        foreach (['view', 'update', 'delete'] as $action) {
            $this->assertFalse($this->access()->allows($this->resource('projects'), $action, $other), $action);
            $this->assertTrue($this->access()->allows($this->resource('projects'), $action, Project::find(1)), $action);
        }
    }

    public function test_totals_filters_and_choices_stay_in_the_company(): void
    {
        $this->assertStringContainsString('30', implode(' ', array_map(strval(...), array_values($this->grid('projects')->totals(['budget' => \Doppar\Desk\Grid\Total::Sum])))));
        $this->assertSame([], $this->names('projects', 'parent:"SECRET one"'));
        $this->assertSame([], $this->names('projects', 'partners:"SECRET one"'));
        $this->assertSame([], $this->names('projects', 'SECRET'));
        $this->assertSame(['Alpha'], $this->names('projects', 'partners:Beta'));

        foreach (['parent.name', 'partners.name', 'name', 'country.name'] as $filter) {
            $this->assertHides($this->grid('projects')->choices($filter), $filter);
            $this->assertHides($this->grid('projects')->choices($filter, 'SEC'), $filter);
        }
    }

    public function test_counts_and_names_of_related_rows_leave_out_other_companies(): void
    {
        $columns = array_values($this->resource('projects')->getGrid()->getColumns());
        $rows = $this->grid('projects')->page($columns, '-partners', 1, 10);
        $text = implode(' ', array_map(static fn(Model $row): string => implode(' ', array_map(static fn($column): string => $column->html($row), $columns)), $rows));

        $this->assertHides($text);
        $this->assertStringContainsString('bob', $text);
        $this->assertSame('Alpha', (string) $rows[0]->name);
        $this->assertSame(1, (int) $rows[0]->partners_count);

        $countries = $this->grid('countries')->page(array_values($this->resource('countries')->getGrid()->getColumns()), '-projects', 1, 10);
        $this->assertSame([1, 1], array_map(static fn(Model $row): int => (int) $row->projects_count, array_values($countries)));
        $this->grid('projects')->page($columns, 'parent.name', 1, 10);
    }

    public function test_related_grids_stay_in_the_company(): void
    {
        $partners = $this->desk->find('projects:1:partners');
        $this->assertInstanceOf(RelatedResource::class, $partners);
        $this->assertSame(['Beta'], $this->namesIn($partners));
        $this->assertNotContains('SECRET two', array_map(static fn(Model $row): string => (string) $row->name, array_values($partners->candidates()->get()->all())));

        $projects = $this->desk->find('countries:1:projects');
        $this->assertSame(['Alpha'], $this->namesIn($projects));
    }

    public function test_a_new_row_gets_the_company_by_itself(): void
    {
        $record = $this->save('projects', null, ['name' => 'Gamma', 'company' => '2', 'company_id' => '2']);

        $this->assertSame(1, (int) Project::find($record->id)->company_id);
        $this->assertArrayNotHasKey('company', $this->resource('projects')->getForm()->getFields());

        $this->open('globex');
        $this->assertSame(2, (int) $this->save('projects', null, ['name' => 'Gamma'])->company_id);
    }

    public function test_a_row_that_belongs_through_another_one_has_to_stay_in_the_company(): void
    {
        $this->assertSame(1, (int) $this->save('tasks', null, ['title' => 'Cut', 'project' => '1'])->project_id);
        $this->assertProblem('project', fn() => $this->save('tasks', null, ['title' => 'Cut', 'project' => '3']));
        $this->assertProblem('project', fn() => $this->save('tasks', Task::find(1), ['project' => '3']));

        $this->expectException(\RuntimeException::class);
        $this->save('tasks', null, ['title' => 'Cut']);
    }

    public function test_a_form_cannot_pick_rows_of_another_company(): void
    {
        $this->assertProblem('parent', fn() => $this->save('projects', Project::find(1), ['parent' => '3']));
        $this->assertProblem('partners', fn() => $this->save('projects', Project::find(1), ['partners' => ['2', '4']]));
        $this->assertProblem('owner', fn() => $this->save('projects', Project::find(1), ['owner' => '2']));

        foreach (['parent', 'partners', 'owner'] as $name) {
            $field = $this->resource('projects')->getForm()->getFields()[$name];
            $this->assertInstanceOf(RelationField::class, $field);
            $this->assertHides($field->choices(''), $name);
            $this->assertHides($field->choices('SEC'), $name);
            $this->assertHides($field->html($name === 'partners' ? ['3', '4'] : '3', false), $name);
        }

        $this->assertStringNotContainsString('bob', (string) json_encode($this->resource('projects')->getForm()->getFields()['owner']->choices('')));
    }

    public function test_saving_keeps_links_to_rows_that_are_hidden_here(): void
    {
        $this->save('projects', Project::find(1), ['partners' => []]);

        $this->assertSame([[1, 3], [4, 3]], $this->pairs());
    }

    public function test_a_person_who_left_keeps_the_name_on_old_rows(): void
    {
        $record = $this->grid('projects')->find('2');
        $field = $this->resource('projects')->getForm()->getFields()['owner'];

        $this->assertStringContainsString('bob', $field->html($field->value($record), false));
        $this->assertSame('Beta 2', (string) $this->save('projects', $record, ['name' => 'Beta 2', 'owner' => '2'])->name);
    }

    public function test_a_unique_value_counts_inside_the_company(): void
    {
        $this->assertProblem('name', fn() => $this->save('projects', null, ['name' => 'Alpha']));
        $this->assertSame('SECRET one', (string) $this->save('projects', null, ['name' => 'SECRET one'])->name);

        $this->pdo->exec('DELETE FROM projects WHERE company_id = 1');
        $this->pdo->exec('CREATE UNIQUE INDEX projects_name ON projects (name)');
        $this->assertProblem('name', fn() => $this->save('projects', null, ['name' => 'SECRET one']));
    }

    public function test_the_order_of_rows_is_kept_apart(): void
    {
        $record = $this->save('projects', null, ['name' => 'Last']);
        $this->assertSame(3, (int) $record->position);

        $sequence = $this->resource('projects')->ownSequence();
        $this->assertNotNull($sequence);
        $this->assertSame(['1', '2', (string) $record->id], array_map(strval(...), $sequence->keys($sequence->scopeOf($record))));
    }

    public function test_a_copy_stays_in_the_company(): void
    {
        $copy = Project::find(1);
        $resource = $this->resource('projects');
        $values = (new Duplicator($resource, $copy, $resource->getForm(), $this->desk, $this->access()))->values();

        $this->assertHides($values);
    }

    public function test_search_and_recent_rows_stay_in_the_company(): void
    {
        $finder = new Finder($this->desk, $this->access(), app(MediaLibrary::class));

        $this->assertSame([], $finder->find('SECRET')['groups']);
        $this->assertNotSame([], $finder->find('Alpha')['groups']);
        $this->assertSame([], $finder->recent(['projects/3', 'tasks/2']));
        $this->assertHides($finder->places());
    }

    public function test_a_search_by_meaning_stays_in_the_company(): void
    {
        $engine = new SimpleEngine();
        $this->container->instance(Meaning::class, new Meaning($engine, new Ledger()));
        $command = new CommandTester(new LearnCommand());
        $command->execute([]);

        $this->assertStringContainsString('4 of 4 rows', $command->getDisplay());
        $this->assertContains('Alpha. Acme. Peru. ann. Beta', $engine->read);
        $this->assertContains('Beta. Acme. Chad. bob', $engine->read);
        $this->assertContains('SECRET two. Globex. Chad. bob. SECRET one. SECRET one', $engine->read);
        $this->assertSame(['Alpha', 'Beta'], $this->names('projects', 'about:"alpha beta secret one two"'));

        $this->open('globex');
        $this->assertSame(['SECRET one', 'SECRET two'], $this->names('projects', 'about:"alpha beta secret one two"'));
    }

    public function test_history_stays_in_the_company(): void
    {
        $this->save('projects', Project::find(1), ['name' => 'Alpha 2']);
        $this->assertSame('1', (string) Change::query()->first()->team_id);
        $this->assertCount(1, $this->grid('activity')->page([], '', 1, 10));

        $this->open('globex');
        $this->assertCount(0, $this->grid('activity')->page([], '', 1, 10));
        $this->assertSame([], app(ChangeLog::class)->of($this->resource('projects'), Project::find(1), 10));
    }

    public function test_files_belong_to_a_company(): void
    {
        $this->pdo->exec("INSERT INTO desk_media (disk, path, name, extension, size, team_id) VALUES ('public', 'a.png', 'Ours', 'png', 1, '1'), ('public', 'b.png', 'SECRET', 'png', 1, '2'), ('public', 'c.png', 'SECRET', 'png', 1, NULL)");

        $rows = $this->resource('media')->records()->get()->all();
        $this->assertSame(['Ours'], array_values(array_map(static fn(Media $media): string => (string) $media->name, $rows)));
        $this->assertFalse($this->access()->allows($this->resource('media'), 'view', Media::query()->where('path', 'b.png')->first()));
        $this->assertTrue(app(MediaLibrary::class)->owns('public', 'b.png'));
    }

    public function test_settings_drafts_and_views_are_kept_apart(): void
    {
        $this->desk->pages([SitePage::class]);
        $page = $this->desk->allPages()[(new SitePage())->slug()];
        $key = $page->settings()->key();
        app(DraftStore::class)->save('1', 'projects', new Draft(['name' => 'Ours']));
        app(ViewStore::class)->save('1', 'projects', 'Mine', 'x', '');

        $this->open('globex');
        $this->assertNotSame($key, $page->settings()->key());
        $this->assertSame([], app(DraftStore::class)->find('1', 'projects')?->values);
        $this->assertSame([], app(ViewStore::class)->all('1', 'projects'));

        $this->open('acme');
        $this->assertSame(['name' => 'Ours'], app(DraftStore::class)->find('1', 'projects')?->values);
        $this->assertCount(1, app(ViewStore::class)->all('1', 'projects'));
    }

    public function test_nothing_can_be_read_while_no_company_is_open(): void
    {
        $this->container->instance('request', new Request());

        $this->assertFalse($this->access()->allows($this->resource('projects'), 'view'));
        $this->expectException(\LogicException::class);
        $this->grid('projects')->rows();
    }

    public function test_code_can_run_for_a_company(): void
    {
        $names = app(Teams::class)->within(Company::find(2), fn(): array => $this->names('projects'));

        $this->assertSame(['SECRET one', 'SECRET two'], $names);
        $this->assertSame(['Alpha', 'Beta'], $this->names('projects'));
    }

    public function test_an_entity_without_a_company_has_to_be_shared_on_purpose(): void
    {
        $this->desk->resources([ArticleResource::class]);

        try {
            $this->names('articles');
            $this->fail('Rows without a company were shown.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('$shared', $exception->getMessage());
        }
    }

    public function test_only_people_of_the_whole_panel_change_what_companies_share(): void
    {
        $countries = $this->resource('countries');
        $this->assertTrue($this->access()->allows($countries, 'view'));
        $this->assertFalse($this->access()->allows($countries, 'update', Country::find(1)));
        $this->assertFalse($this->access()->allows($countries, 'create'));
        $this->assertFalse($this->access()->allows($this->resource('users'), 'view'));
        $this->assertFalse($this->access()->allows($this->resource('roles'), 'view'));

        $this->roles()->promote($this->person('root'));
        $this->actor = $this->person('root');
        $this->assertTrue($this->access()->allows($countries, 'update', Country::find(1)));
        $this->assertTrue($this->access()->allows($this->resource('users'), 'view'));
        $this->assertCount(4, $this->resource('users')->records()->get()->all());
    }

    public function test_a_role_counts_only_in_its_company(): void
    {
        $this->roles()->promote($this->person('root'));
        $writer = $this->role('Writer', ['projects.view', 'projects.update']);
        $this->roles()->assignIn(Company::find(1), $this->person('cat'), [(int) $writer->id]);
        $this->actor = $this->person('cat');

        $this->assertTrue($this->access()->allows($this->resource('projects'), 'update', Project::find(1)));
        $this->assertFalse($this->access()->allows($this->resource('projects'), 'delete', Project::find(1)));

        $this->open('globex');
        $this->assertFalse($this->access()->allows($this->resource('projects'), 'view'));
    }

    public function test_an_administrator_of_one_company_is_nobody_elsewhere(): void
    {
        $this->roles()->promote($this->person('root'));
        $this->roles()->assignIn(Company::find(1), $this->person('ann'), [$this->roles()->administrator()]);

        $this->assertTrue($this->access()->allows($this->resource('projects'), 'delete', Project::find(1)));
        $this->assertFalse($this->access()->managesTeams());
        $this->assertFalse($this->access()->mayOpenTeam(Company::find(2)));
        $this->assertFalse($this->access()->allows($this->resource('users'), 'view'));
        $this->assertFalse($this->access()->allows($this->resource('roles'), 'assign'));
        $this->assertFalse($this->access()->allows($this->resource('countries'), 'delete', Country::find(1)));
        $this->assertFalse($this->access()->allows($this->resource('companies'), 'create'));
        $this->assertFalse($this->access()->allows($this->resource('companies'), 'delete', Company::find(1)));
        $this->assertTrue($this->access()->allows($this->resource('companies'), 'update', Company::find(1)));
        $this->assertFalse($this->access()->allows($this->resource('companies'), 'view', Company::find(2)));
        $this->assertCount(1, $this->resource('companies')->records()->get()->all());
        $this->assertArrayNotHasKey('companies', $this->desk->visible());
    }

    public function test_the_last_administrator_of_a_company_stays(): void
    {
        $this->roles()->promote($this->person('root'));
        $administrator = $this->roles()->administrator();
        $this->roles()->assignIn(Company::find(1), $this->person('ann'), [$administrator]);

        try {
            app(Members::class)->remove(Company::find(1), $this->person('ann'));
            $this->fail('The last administrator was removed.');
        } catch (\RuntimeException) {
            $this->assertTrue(app(Members::class)->has($this->person('ann'), Company::find(1)));
            $this->assertSame([$administrator], array_keys($this->roles()->here($this->person('ann'))));
        }

        $this->actor = $this->person('root');
        app(Members::class)->remove(Company::find(1), $this->person('ann'));
        $this->assertFalse(app(Members::class)->has($this->person('ann'), Company::find(1)));
    }

    public function test_members_are_the_people_of_the_company(): void
    {
        $this->assertSame(['ann', 'cat'], $this->names('team-people'));
        $this->assertNull($this->grid('team-people')->find('2'));

        $this->roles()->promote($this->person('root'));
        $this->roles()->assignIn(Company::find(1), $this->person('ann'), [$this->roles()->administrator()]);
        $writer = $this->role('Writer', ['projects.view']);
        $this->save('team-people', $this->person('cat'), ['roles' => [(string) $writer->id]]);

        $this->assertSame(['Writer'], $this->rolesHere('cat'));
        $this->assertSame([], $this->roles()->everywhere($this->person('cat')));
        $this->assertSame(['cat'], $this->names('team-people', 'roles:Writer'));

        $this->open('globex');
        $this->assertSame([], $this->rolesHere('cat'));
        $this->actor = $this->person('root');
        $this->assertSame([], $this->names('team-people', 'roles:Writer'));
    }

    public function test_a_long_list_of_people_is_asked_in_the_database(): void
    {
        $rows = [];

        for ($id = 100; $id < 1200; $id++) {
            $rows[] = "('1', '{$id}')";
        }

        $this->pdo->exec('INSERT INTO desk_team_user (team_id, user_id) VALUES ' . implode(', ', $rows));
        $this->assertSame(['ann', 'cat'], $this->names('team-people'));
    }

    public function test_an_invitation_brings_somebody_in(): void
    {
        $this->roles()->promote($this->person('root'));
        $writer = $this->role('Writer', ['projects.view']);
        app(Invitations::class)->send(' BOB@example.com ', [(int) $writer->id]);
        $invitation = Invitation::query()->first();
        $token = $this->renew($invitation);

        $this->assertSame('bob@example.com', (string) $invitation->email);
        $this->assertNull(app(Invitations::class)->find((string) $invitation->id, 'wrong'));
        $this->assertSame('/desk/team/acme', app(Invitations::class)->accept(app(Invitations::class)->find((string) $invitation->id, $token), $this->person('bob')));
        $this->assertTrue(app(Members::class)->has($this->person('bob'), Company::find(1)));
        $this->assertSame(['Writer'], $this->rolesHere('bob'));
        $this->assertNull(app(Invitations::class)->find((string) $invitation->id, $token));

        $this->expectException(InvalidInput::class);
        app(Invitations::class)->send('bob@example.com', []);
    }

    public function test_nobody_invites_people_with_more_than_they_may_give(): void
    {
        $this->roles()->promote($this->person('root'));
        $reader = $this->role('Reader', ['projects.view']);
        $host = $this->role('Host', ['team-members.view', 'team-members.invite', 'team-people.view', 'team-people.assign', 'projects.view']);
        $this->roles()->assignIn(Company::find(1), $this->person('cat'), [(int) $host->id]);
        $this->actor = $this->person('cat');
        $members = $this->desk->allPages()['team-members'];
        $form = fn(): Form => (new ButtonResource($members, $members->getButtons()['invite']))->getForm();
        $invite = fn(array $roles): mixed => (new FormWriter($form()))->save(new Answers(), ['email' => 'new@example.com', 'roles' => array_map(strval(...), $roles)]);

        $invite([(int) $reader->id]);
        $this->assertProblem('roles', fn() => $invite([$this->roles()->administrator()]));
    }

    public function test_an_open_grid_keeps_its_company_and_stops_when_the_person_leaves(): void
    {
        $this->actor = $this->person('cat');
        $grid = new GridComponent();
        $grid->resource = 'projects';
        $grid->mount();
        $this->open('globex');
        $grid->hydrateLifecycle();
        $this->assertSame('1', app(Teams::class)->key());

        app(Members::class)->remove(Company::find(1), $this->person('cat'));
        $this->expectException(HttpException::class);
        $grid->hydrateLifecycle();
    }

    public function test_a_mail_server_that_is_down_is_not_called_a_success(): void
    {
        $mail = (new MailService())->driver(new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void
            {
                throw new \RuntimeException('Connection refused');
            }

            public function __toString(): string
            {
                return 'mailbox://';
            }
        });
        $this->container->instance('mail', $mail);
        $this->container->instance(MailInterface::class, $mail);

        $this->expectExceptionMessage('The email could not be sent.');
        app(Invitations::class)->send('new@example.com', []);
    }

    public function test_an_old_or_cancelled_invitation_does_not_work(): void
    {
        app(Invitations::class)->send('new@example.com', []);
        $invitation = Invitation::query()->first();
        $token = $this->renew($invitation);
        $this->assertNotNull(app(Invitations::class)->find((string) $invitation->id, $token));

        $this->open('globex');
        $this->assertSame([], $this->names('team-invitations'));
        $this->assertFalse($this->access()->allows($this->resource('team-invitations'), 'delete', $invitation));

        Invitation::query()->where('id', $invitation->id)->update(['expires_at' => '2020-01-01 00:00:00']);
        $this->assertNull(app(Invitations::class)->find((string) $invitation->id, $token));
    }

    public function test_addresses_name_the_company(): void
    {
        $this->assertSame('/desk/team/acme', $this->desk->url());
        $this->assertSame('/desk/team/acme/projects', $this->desk->url('projects'));
        $this->assertSame('/desk/login', $this->desk->url('login'));
        $this->assertSame('/desk/assets/desk.js', $this->desk->url('assets/desk.js'));
        $this->assertSame('/desk/team/globex/companies/record/2', $this->desk->recordUrl($this->resource('companies'), Company::find(2)));
        $this->assertNull(app(Teams::class)->find('nobody'));
        $this->assertNull(app(Teams::class)->find(''));
    }

    public function test_people_can_switch_only_between_their_companies(): void
    {
        $names = fn(string $person, string $search = ''): array => $this->as($person, static fn(): array => array_column(app(Switcher::class)->find($search)['teams'], 'name'));

        $this->assertSame(['Acme'], $names('ann'));
        $this->assertSame(['Acme', 'Globex'], $names('cat'));
        $this->assertSame(['Globex'], $names('cat', 'glo'));
        $this->assertSame([], $names('cat', '%'));
        $this->assertSame([], $names('root'));

        $this->roles()->promote($this->person('root'));
        $this->assertSame(['Acme', 'Globex'], $names('root'));
        $this->assertSame('Globex', (string) $this->as('cat', static fn(): ?Model => app(Switcher::class)->home('2'))->name);
        $this->assertSame('Acme', (string) $this->as('ann', static fn(): ?Model => app(Switcher::class)->home('2'))->name);
        $this->assertNotNull($this->as('root', static fn(): ?Model => app(Switcher::class)->home(null)));
    }

    public function test_who_creates_a_company_runs_it(): void
    {
        $this->roles()->promote($this->person('root'));
        $this->assertFalse($this->access()->mayCreateTeam());
        $team = app(Switcher::class)->create('Acme');

        $this->assertSame('acme-2', (string) $team->slug);
        $this->assertTrue(app(Members::class)->has($this->person('ann'), $team));
        app(Teams::class)->open($team);
        $this->assertTrue($this->access()->allows($this->resource('projects'), 'create'));
        $this->assertSame([], $this->names('projects'));
    }

    public function test_memberships_go_with_the_person_and_with_the_company(): void
    {
        $this->roles()->assignIn(Company::find(2), $this->person('cat'), [(int) $this->role('Writer', [])->id]);
        $this->person('cat')->delete();
        $this->assertSame(0, Membership::query()->where('user_id', '3')->count());
        $this->assertSame(0, TeamAssignment::query()->count());

        Company::find(2)->delete();
        $this->assertSame(0, Membership::query()->where('team_id', '2')->count());
    }

    public function test_every_page_of_the_panel_accepts_the_company_in_its_address(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/src/DeskLauncher.php');
        $panel = substr($source, (int) strpos($source, '$routes = ['));
        $this->assertGreaterThan(50, preg_match_all("/\\[(\\w+Controller)::class, '(\\w+)'\\]/", $panel, $actions, PREG_SET_ORDER));

        foreach ($actions as [, $class, $method]) {
            if ($class === 'TeamController' && $method !== 'index') {
                continue;
            }

            $names = array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getName(), (new \ReflectionMethod("Doppar\\Desk\\Http\\{$class}", $method))->getParameters());
            $this->assertContains(Teams::PATH, $names, "{$class}::{$method}");
        }
    }

    public function test_every_query_of_the_panel_passes_the_limit(): void
    {
        $allowed = [
            'Account/' => 'people log in before a company is open',
            'Roles/' => 'roles belong to the whole panel or name the company',
            'Teams/' => 'the limit itself',
            'Notifications/Inbox.php' => 'messages belong to a person',
            'Support/Languages.php' => 'the language belongs to a person',
            'Pages/Setting.php' => 'the name of the settings holds the company',
            'Pages/SettingStore.php' => 'the name of the settings holds the company',
            'Views/ViewStore.php' => 'the name of the grid holds the company',
            'Form/DraftStore.php' => 'the name of the form holds the company',
            'History/ChangeLog.php' => 'the company is a condition there',
            'History/Undo.php' => 'reads a row again that passed the limit',
            'History/Recorder.php' => 'reads a row again that passed the limit',
            'History/Timeline.php' => 'compares two queries and runs none',
            'Support/ChangesRecords.php' => 'looks if a row that passed the limit is gone',
            'Grid/Sequence.php' => 'the company is a part of the order',
            'Media/MediaLibrary.php' => 'keeps files that any company uses',
            'Meaning/Meaning.php' => 'learns the rows of every company, and a search only shows those in records()',
            'Search/TextSearch.php' => 'finds the keys of every company, and a search only shows those in records()',
            'Form/Fields/FileField.php' => 'keeps files that any row uses',
            'Resource.php' => 'the limit is added in records()',
            'Deleted/DeletedResource.php' => 'the limit is added in records()',
            'Related/RelatedResource.php' => 'the limit is added in records()',
            'Pages/SettingsResource.php' => 'the limit is added in records()',
            'History/ActivityResource.php' => 'the limit is added in records()',
        ];
        $open = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__) . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = str_replace('\\', '/', substr($file->getPathname(), strlen(dirname(__DIR__) . '/src/')));
            $lines = file($file->getPathname()) ?: [];

            foreach ($lines as $number => $line) {
                $isQuery = preg_match('/newQuery\(\)|::query\(\)|(parent|child|source|resource)->query\(\)|->bucket\(|::find\(/', $line) === 1 && !str_starts_with($name, 'Files/') && !str_contains($line, 'Uploads::find');
                $isLimited = preg_match('/limit(Related|Owned)?\(|\$limit\(/', $line) === 1 || preg_match('/getLastPivotTable|\[\'sql\' => \$all\]|toSql/', $line) === 1;
                $isKnown = array_any(array_keys($allowed), static fn(string $path): bool => str_starts_with($name, $path));

                if ($isQuery && !$isLimited && !$isKnown) {
                    $open[] = "{$name}:" . ($number + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([
            'Form/Fields/RelationField.php $query = fn(): Builder => $this->link()[\'related\']->newQuery();',
            'Form/FormWriter.php $others = $record->newQuery()->withoutSoftDeleteScope();',
            'Grid/Filters/Facet.php $query = $this->related->newQuery();',
        ], $this->sorted(array_map(static fn(string $line): string => (string) preg_replace('/:\d+ /', ' ', $line), $open)));
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private function sorted(array $lines): array
    {
        sort($lines);

        return $lines;
    }

    private function open(string $address): void
    {
        app(Teams::class)->open(app(Teams::class)->find($address) ?? throw new \LogicException($address));
    }

    private function access(): Access
    {
        return app(Access::class);
    }

    private function roles(): Roles
    {
        return app(Roles::class);
    }

    private function resource(string $slug): Resource
    {
        return $this->desk->findOrAbort($slug);
    }

    private function grid(string $slug, string $filter = ''): GridQuery
    {
        $resource = $this->resource($slug);

        return new GridQuery($resource, $resource->getGrid(), $filter);
    }

    /**
     * @return list<string>
     */
    private function names(string $slug, string $filter = ''): array
    {
        return $this->namesIn($this->resource($slug), $filter);
    }

    /**
     * @return list<string>
     */
    private function namesIn(Resource $resource, string $filter = ''): array
    {
        $rows = (new GridQuery($resource, $resource->getGrid(), $filter))->rows()->orderBy($resource->newEntity()->getKeyName())->get()->all();

        return array_values(array_map($resource->titleOf(...), $rows));
    }

    private function person(string $name): Member
    {
        return Member::query()->where('name', $name)->first();
    }

    private function as(string $name, \Closure $run): mixed
    {
        $before = $this->actor;
        $this->actor = $this->person($name);

        try {
            return $run();
        } finally {
            $this->actor = $before;
        }
    }

    /**
     * @param list<string> $permissions
     */
    private function role(string $name, array $permissions): Role
    {
        $role = Role::create(['name' => $name, 'permissions' => json_encode($permissions)]);
        $this->roles()->flush();

        return $role;
    }

    /**
     * @return list<string>
     */
    private function rolesHere(string $name): array
    {
        return array_values(array_map(static fn(Role $role): string => (string) $role->name, $this->roles()->here($this->person($name))));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function save(string $slug, ?Model $record, array $values): Model
    {
        $resource = $this->resource($slug);

        return (new FormWriter($resource->getForm(), true, $resource))->save($record ?? $resource->newEntity(), $values);
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private function pairs(): array
    {
        return array_map(static fn(array $row): array => [(int) $row[0], (int) $row[1]], $this->pdo->query('SELECT project_id, partner_id FROM project_partner ORDER BY project_id, partner_id')->fetchAll(\PDO::FETCH_NUM));
    }

    private function renew(Invitation $invitation): string
    {
        Invitation::query()->where('id', $invitation->id)->update(['token' => hash('sha256', 'secret')]);

        return 'secret';
    }

    private function assertHides(mixed $shown, string $message = ''): void
    {
        $this->assertStringNotContainsString('SECRET', is_string($shown) ? $shown : (string) json_encode($shown), $message);
    }

    private function assertProblem(string $field, \Closure $save): void
    {
        try {
            $save();
            $this->fail("The field {$field} was accepted.");
        } catch (InvalidForm $exception) {
            $this->assertArrayHasKey($field, $exception->errors);
        }
    }
}
