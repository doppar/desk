<?php

namespace Doppar\Desk\Tests;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Dashboard;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\FormWriter;
use Doppar\Desk\Form\InvalidForm;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Actions\DeleteAction;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Assignment;
use Doppar\Desk\Roles\Catalogue;
use Doppar\Desk\Roles\ForgetRoles;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\ChangesRecords;
use Doppar\Desk\Tests\Support\Article;
use Doppar\Desk\Tests\Support\ArticleResource;
use Doppar\Desk\Tests\Support\Member;
use Doppar\Desk\Widgets\NumberWidget;
use Phaseolies\Config\Config;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Phaseolies\Database\Entity\Model;

class RolesTest extends TestCase
{
    private ?object $actor = null;

    protected function settings(): array
    {
        return [
            'hashing' => ['driver' => 'bcrypt', 'bcrypt' => ['rounds' => 4]],
            'auth' => ['default' => 'web', 'actors' => ['web' => ['model' => Member::class, 'session_key' => 'user_id']]],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->container->singleton('auth', static fn() => new class {
            public function check(): bool
            {
                return false;
            }
        });
        $this->guard->resolveUserUsing(fn(): ?object => $this->actor);
        $this->actor = $this->person('ann');
        HookHandler::register(Member::class, ['after_deleted' => ForgetRoles::class]);
    }

    protected function createTables(): void
    {
        parent::createTables();

        $key = match ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'INTEGER PRIMARY KEY AUTO_INCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY',
        };
        $this->pdo->exec('DROP TABLE IF EXISTS members');
        $this->pdo->exec("CREATE TABLE members (id {$key}, name VARCHAR(255), email VARCHAR(191) UNIQUE, password VARCHAR(255))");
    }

    public function test_nothing_changes_until_there_is_an_administrator(): void
    {
        $this->assertFalse($this->roles()->isActive());
        $this->assertTrue($this->may('articles', 'delete'));
        $this->assertTrue($this->may('roles', 'view'));
        $this->assertFalse($this->may('roles', 'create'));
        $this->assertArrayNotHasKey('roles', $this->desk()->find('users')->getForm()->getFieldsFor(true));
    }

    public function test_people_without_a_role_see_nothing_from_then_on(): void
    {
        $this->roles()->promote($this->person('root'));

        $this->assertTrue(app(Access::class)->canOpen());
        $this->assertSame([], $this->desk()->visible());
        $this->assertFalse($this->may('articles', 'view'));

        $this->actor = $this->person('root');
        $this->assertTrue($this->may('articles', 'delete'));
        $this->assertTrue($this->may('roles', 'create'));
        $this->assertSame(['articles', 'users', 'roles', 'activity', 'media'], array_keys($this->desk()->visible()));
    }

    public function test_a_role_allows_what_it_holds_and_no_more(): void
    {
        $this->hire('ann', 'Writer', ['articles.view', 'articles.update']);

        $this->assertTrue($this->may('articles', 'view'));
        $this->assertTrue($this->may('articles', 'update', $this->article()));
        $this->assertFalse($this->may('articles', 'delete', $this->article()));
        $this->assertFalse($this->may('users', 'view'));
        $this->assertSame(['articles'], array_keys($this->desk()->visible()));
    }

    public function test_selected_rows_offer_only_what_a_role_allows(): void
    {
        $this->assertSame(['archive', 'delete'], $this->offered());

        $this->hire('ann', 'Writer', ['articles.view', 'articles.update']);
        $this->assertSame(['archive'], $this->offered());

        $this->hire('ann', 'Cleaner', ['articles.view', 'articles.delete']);
        $this->assertSame(['archive', 'delete'], $this->offered());
    }

    public function test_roles_add_up(): void
    {
        $this->hire('ann', 'Writer', ['articles.view', 'articles.update']);
        $this->hire('ann', 'Cleaner', ['articles.view', 'articles.delete']);

        $this->assertTrue($this->may('articles', 'update'));
        $this->assertTrue($this->may('articles', 'delete'));
        $this->assertFalse($this->may('articles', 'create'));
    }

    public function test_rules_of_the_application_have_the_last_word(): void
    {
        $this->hire('ann', 'Writer', ['articles.view', 'articles.update', 'articles.delete']);
        $this->guard->define('articles.update', static fn(object $user, ?Article $article = null): bool => $article === null || (int) $article->id === 1);

        $this->assertTrue($this->may('articles', 'update', $this->article(1)));
        $this->assertFalse($this->may('articles', 'update', $this->article(2)));

        $this->guard->define('articles.create', static fn(object $user): bool => true);
        $this->assertFalse($this->may('articles', 'create'));

        $this->roles()->promote($this->actor);
        $this->assertFalse($this->may('articles', 'update', $this->article(2)));
    }

    public function test_a_role_opens_the_panel_unless_the_application_decides_that_itself(): void
    {
        $this->hire('ann', 'Writer', ['articles.view']);
        $guard = new Authorizer();
        $guard->resolveUserUsing(fn(): ?object => $this->actor);
        $access = new Access($guard, $this->roles());

        $this->assertTrue($access->isAllowed());
        $this->actor = $this->person('stranger');
        $this->assertFalse($access->isAllowed());
        $this->actor = null;
        $this->assertFalse($access->isAllowed());

        $this->actor = $this->person('ann');
        $guard->define('viewDesk', static fn(object $user): bool => false);
        $this->assertFalse($access->isAllowed());
    }

    public function test_a_user_of_another_kind_does_not_borrow_a_role(): void
    {
        $this->hire('ann', 'Writer', ['articles.view']);
        $this->actor = (object) ['id' => $this->person('ann')->id];

        $this->assertFalse($this->may('articles', 'view'));
    }

    public function test_permissions_come_from_the_resources(): void
    {
        $custom = new class () extends ArticleResource {
            protected ?string $slug = 'stories';

            public function grid(\Doppar\Desk\Grid\Grid $grid): \Doppar\Desk\Grid\Grid
            {
                return $grid->actions([Action::make('publish')->ability('publish'), DeleteAction::make()]);
            }
        };
        $permissions = (new Catalogue($this->desk()->resources([$custom::class])))->permissions();

        $this->assertContains('stories.publish', $permissions);
        $this->assertContains('media.view', $permissions);
        $this->assertContains('roles.assign', $permissions);
        $this->assertContains('users.create', $permissions);
        $this->assertSame($permissions, array_values(array_unique($permissions)));
    }

    public function test_a_role_is_saved_with_what_it_needs_and_without_what_does_not_exist(): void
    {
        $this->roles()->promote($this->actor);
        $role = $this->save('roles', null, ['name' => 'Writer', 'permissions' => ['articles.update', 'articles.fly', 'ghosts.view', '*', 'articles']]);

        $this->assertInstanceOf(Role::class, $role);
        $this->assertSame(['articles.view', 'articles.update'], $role->permissions());
        $this->assertFalse($role->isAdministrator());

        $this->assertProblem('name', fn() => $this->save('roles', null, ['name' => 'Writer', 'permissions' => []]));
    }

    public function test_a_form_cannot_make_a_role_an_administrator(): void
    {
        $this->roles()->promote($this->actor);
        $role = $this->save('roles', null, ['name' => 'Sneaky', 'is_admin' => '1', 'permissions' => []]);

        $this->assertFalse(Role::find($role->getKey())->isAdministrator());
    }

    public function test_nobody_can_allow_more_than_they_may_do(): void
    {
        $this->hire('ann', 'Manager', ['articles.view', 'roles.view', 'roles.create', 'roles.update', 'roles.delete']);

        $this->assertProblem('permissions', fn() => $this->save('roles', null, ['name' => 'Strong', 'permissions' => ['articles.delete']]));
        $weak = $this->save('roles', null, ['name' => 'Reader', 'permissions' => ['articles.view']]);
        $this->assertProblem('permissions', fn() => $this->save('roles', $weak, ['permissions' => ['articles.view', 'articles.delete']]));

        $own = Role::query()->where('name', 'Manager')->first();
        $this->assertProblem('permissions', fn() => $this->save('roles', $own, ['permissions' => ['users.update']]));

        $strong = $this->role('Boss', ['articles.view', 'articles.delete']);
        $this->assertFalse($this->may('roles', 'update', $strong));
        $this->assertFalse($this->may('roles', 'delete', $strong));
        $this->assertTrue($this->may('roles', 'delete', $weak));
    }

    public function test_the_administrator_role_cannot_be_changed(): void
    {
        $this->roles()->promote($this->actor);
        $role = Role::query()->where('is_admin', true)->first();

        $this->assertTrue($this->may('roles', 'view', $role));
        $this->assertFalse($this->may('roles', 'update', $role));
        $this->assertFalse($this->may('roles', 'delete', $role));
    }

    public function test_people_get_roles_in_the_form_for_users(): void
    {
        $this->roles()->promote($this->actor);
        $writer = $this->role('Writer', ['articles.view']);
        $bob = $this->save('users', null, ['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'correct horse', 'roles' => [(string) $writer->id]]);

        $this->assertSame(['Writer'], $this->namesOf($bob));
        $this->save('users', $bob, ['roles' => []]);
        $this->assertSame([], $this->namesOf($bob));
        $this->assertProblem('roles', fn() => $this->save('users', $bob, ['roles' => ['999']]));
    }

    public function test_nobody_can_give_a_role_that_allows_more_than_they_may_do(): void
    {
        $this->hire('ann', 'Manager', ['articles.view', 'users.view', 'users.update', 'roles.view', 'roles.assign']);
        $reader = $this->role('Reader', ['articles.view']);
        $boss = $this->role('Boss', ['articles.delete']);
        $admin = Role::query()->where('is_admin', true)->first();
        $bob = $this->person('bob');

        $this->save('users', $bob, ['roles' => [(string) $reader->id]]);
        $this->assertSame(['Reader'], $this->namesOf($bob));

        foreach ([$boss, $admin] as $role) {
            $this->assertProblem('roles', fn() => $this->save('users', $bob, ['roles' => [(string) $role->id]]));
            $this->assertProblem('roles', fn() => $this->save('users', $this->actor, ['roles' => [(string) $role->id]]));
        }

        $this->assertSame(['Reader'], $this->namesOf($bob));
    }

    public function test_roles_stay_as_they_are_for_those_who_may_not_give_them(): void
    {
        $this->hire('ann', 'Clerk', ['articles.view', 'users.view', 'users.update']);
        $reader = $this->role('Reader', ['articles.view']);
        $bob = $this->person('bob');

        $this->assertTrue($this->desk()->find('users')->getForm()->getFields()['roles']->isLocked());
        $this->save('users', $bob, ['name' => 'Robert', 'roles' => [(string) $reader->id]]);
        $this->assertSame([], $this->namesOf($bob));
        $this->assertSame('Robert', $this->person('bob')->name);
    }

    public function test_nobody_can_change_a_person_who_may_do_more(): void
    {
        $this->hire('ann', 'Clerk', ['users.view', 'users.update', 'users.delete']);
        $this->hire('bob', 'Boss', ['users.view', 'users.update', 'users.delete', 'articles.view']);

        foreach (['root', 'bob'] as $name) {
            $this->assertTrue($this->may('users', 'view', $this->person($name)));
            $this->assertFalse($this->may('users', 'update', $this->person($name)), $name);
            $this->assertFalse($this->may('users', 'delete', $this->person($name)), $name);
        }

        $this->assertTrue($this->may('users', 'update', $this->person('ann')));
        $this->assertTrue($this->may('users', 'update', $this->person('carl')));
    }

    public function test_the_last_administrator_stays(): void
    {
        $this->roles()->promote($this->actor);

        $this->assertRefused(fn() => $this->save('users', $this->actor, ['roles' => []]));
        $this->assertTrue($this->roles()->isAdministrator($this->person('ann')));

        $this->assertRefused(fn() => $this->remove($this->person('ann')));
        $this->assertTrue($this->roles()->isAdministrator($this->person('ann')));

        $this->roles()->promote($this->person('bob'));
        $this->remove($this->person('ann'));
        $this->assertFalse(Member::query()->where('email', 'ann@example.com')->exists());
        $this->assertRefused(fn() => $this->remove($this->person('bob')));
    }

    public function test_an_administrator_who_is_gone_does_not_count(): void
    {
        $this->roles()->promote($this->actor);
        Assignment::create(['role_id' => Role::query()->where('is_admin', true)->first()->id, 'user_id' => '4711']);
        $this->roles()->flush();

        $this->assertRefused(fn() => $this->save('users', $this->actor, ['roles' => []]));
    }

    public function test_roles_stay_in_force_when_no_administrator_is_left(): void
    {
        $this->roles()->promote($this->person('root'));
        $this->person('root')->delete();

        $this->assertTrue($this->roles()->isActive());
        $this->assertFalse($this->may('articles', 'view'));
    }

    public function test_nothing_is_left_of_people_and_roles_that_are_deleted(): void
    {
        $this->hire('ann', 'Writer', ['articles.view']);
        $this->hire('bob', 'Writer', ['articles.view']);
        $bob = $this->person('bob');
        $bob->delete();
        $this->assertSame(0, Assignment::query()->where('user_id', (string) $bob->id)->count());

        Role::query()->where('name', 'Writer')->first()->delete();
        $this->assertFalse($this->may('articles', 'view'));
        $this->assertSame(1, Assignment::query()->count());
    }

    public function test_the_grid_of_users_shows_and_filters_roles(): void
    {
        $this->hire('ann', 'Writer', ['articles.view']);
        $this->hire('bob', 'Editor', ['articles.view']);
        $this->person('carl');

        $this->assertSame(['ann'], $this->people('roles:writer'));
        $this->assertSame(['ann', 'bob'], $this->people('roles:writer,editor'));
        $this->assertSame(['bob', 'carl', 'root'], $this->people('-roles:writer'));
        $this->assertSame(['carl'], $this->people('roles:none'));
        $this->assertSame(['ann', 'bob', 'root'], $this->people('roles:any'));

        $column = $this->desk()->find('users')->getGrid()->getColumns()['roles'];
        $this->assertStringContainsString('Writer', $column->html($this->person('ann')));
    }

    public function test_the_roles_of_a_page_are_read_at_once(): void
    {
        $this->hire('ann', 'Writer', ['articles.view']);

        foreach (range(1, 12) as $number) {
            $this->person("extra{$number}");
        }

        $this->roles()->flush();
        $users = $this->desk()->find('users');
        $grid = $users->getGrid();
        $rows = (new GridQuery($users, $grid))->page(array_values($grid->getColumns()), 'id', 1, 20);
        $this->pdo->exec('DROP TABLE desk_role_user');

        $this->assertCount(14, $rows);

        foreach ($rows as $row) {
            $this->assertIsArray($grid->getColumns()['roles']->value($row));
        }
    }

    public function test_the_page_for_roles_counts_people(): void
    {
        $this->hire('ann', 'Writer', ['articles.view']);
        $this->hire('bob', 'Writer', ['articles.view']);
        $source = $this->desk()->roles();
        $grid = $source->getGrid();
        $rows = (new GridQuery($source, $grid))->page(array_values($grid->getColumns()), 'name', 1, 20);
        $cells = array_map(static fn(Model $row): array => array_map(static fn($column): string => strip_tags($column->html($row)), $grid->getColumns()), $rows);

        $this->assertSame(['name' => 'Administrator', 'description' => 'May do everything.', 'permissions' => 'Everything', 'people' => '1'], $cells[0]);
        $this->assertSame('2', $cells[1]['people']);
        $this->assertSame('1', $cells[1]['permissions']);
    }

    public function test_the_form_shows_what_cannot_be_allowed(): void
    {
        $this->hire('ann', 'Manager', ['articles.view', 'roles.view', 'roles.create']);
        $html = $this->desk()->roles()->getForm()->getFields()['permissions']->html(['articles.view'], true);

        $this->assertMatchesRegularExpression('/value="articles\.view"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="articles\.view"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/value="articles\.delete"[^>]*disabled/', $html);
    }

    public function test_roles_can_be_turned_off(): void
    {
        $this->roles()->promote($this->person('root'));
        Config::set('desk.roles', false);

        $this->assertFalse($this->roles()->isActive());
        $this->assertNull($this->desk()->roles());
        $this->assertTrue($this->may('articles', 'delete'));
    }

    public function test_roles_and_the_people_who_get_them_have_a_history(): void
    {
        $this->roles()->promote($this->actor);
        $editor = $this->role('Editor', ['articles.view']);
        $bob = $this->person('bob');
        $save = function (string $resource, Model $record, array $input): void {
            $source = $this->desk()->find($resource);
            (new FormWriter($source->getForm(), resource: $source))->save($record, $input);
        };

        $save('users', $bob, ['roles' => [(string) $editor->id]]);
        $save('users', $this->person('bob'), ['roles' => []]);
        $save('roles', $editor, ['permissions' => ['articles.view', 'articles.history']]);

        $this->assertSame([
            ['updated', '', ['roles' => ['from' => [], 'to' => [(string) $editor->id]]]],
            ['updated', '', ['roles' => ['from' => [(string) $editor->id], 'to' => []]]],
        ], $this->changesOf('users', $bob->id));
        $this->assertSame([
            ['updated', '', ['permissions' => ['from' => ['articles.view'], 'to' => ['articles.view', 'articles.history']]]],
        ], $this->changesOf('roles', $editor->id));
    }

    public function test_a_role_has_to_allow_the_history(): void
    {
        $this->hire('bob', 'Editor', ['articles.view', 'articles.update']);
        $this->hire('eve', 'Auditor', ['articles.view', 'articles.history', 'activity.view']);

        $this->actor = $this->person('bob');
        $this->assertFalse($this->may('articles', 'history', $this->article()));
        $this->assertFalse($this->may('activity', 'view'));
        $this->actor = $this->person('eve');
        $this->assertTrue($this->may('articles', 'history', $this->article()));
        $this->assertFalse($this->may('articles', 'undo', $this->article()));
        $this->assertTrue($this->may('activity', 'view'));
    }

    public function test_the_panel_works_without_the_tables(): void
    {
        $this->pdo->exec('DROP TABLE desk_role_user');
        $this->pdo->exec('DROP TABLE desk_roles');

        $this->assertFalse($this->roles()->isActive());
        $this->assertTrue($this->may('articles', 'view'));
        $this->assertTrue($this->person('bob')->delete());
    }

    public function test_a_second_administrator_uses_the_same_role(): void
    {
        $this->roles()->promote($this->actor);
        $this->roles()->promote($this->actor);
        $this->roles()->promote($this->person('bob'));

        $this->assertSame(1, Role::query()->count());
        $this->assertSame(2, Assignment::query()->count());
    }

    private function roles(): Roles
    {
        return app(Roles::class);
    }

    private function desk(): DeskManager
    {
        return new DeskManager(app(Access::class))->resources([ArticleResource::class]);
    }

    private function may(string $resource, string $action, ?Model $record = null): bool
    {
        $source = $this->desk()->find($resource);
        $this->assertInstanceOf(Resource::class, $source);

        return app(Access::class)->allows($source, $action, $record);
    }

    private function article(int $id = 1): Article
    {
        return Article::find($id);
    }

    private function person(string $name): Member
    {
        $email = "{$name}@example.com";

        return Member::query()->where('email', $email)->first() ?? Member::create(['name' => $name, 'email' => $email, 'password' => 'x']);
    }

    public function test_a_widget_without_a_resource_needs_a_permission_of_its_own(): void
    {
        $desk = $this->desk();
        $desk->dashboard(new class extends Dashboard {
            public function widgets(): array
            {
                return [NumberWidget::make('Articles')->of(ArticleResource::class), NumberWidget::make('Revenue')->using(fn(): int => 5)];
            }
        });
        $this->hire('ann', 'Reader', ['articles.view']);
        $this->assertSame(['articles'], array_keys($desk->board()->visible()));

        $this->role('Reader', [])->update(['permissions' => json_encode(['dashboard.revenue'])]);
        $this->roles()->flush();
        $this->assertSame(['revenue'], array_keys($desk->board()->visible()));

        $entries = array_column((new Catalogue($desk))->entries(), 'abilities', 'slug');
        $this->assertSame(['revenue' => 'Revenue'], $entries['dashboard']);
    }

    /**
     * @param list<string> $permissions
     */
    private function role(string $name, array $permissions): Role
    {
        return Role::query()->where('name', $name)->first() ?? Role::create(['name' => $name, 'permissions' => json_encode($permissions)]);
    }

    /**
     * @param list<string> $permissions
     */
    private function hire(string $person, string $name, array $permissions): void
    {
        $this->roles()->promote($this->person('root'));
        Assignment::create(['role_id' => $this->role($name, $permissions)->id, 'user_id' => (string) $this->person($person)->id]);
        $this->roles()->flush();
    }

    /**
     * @return list<string>
     */
    private function namesOf(Model $person): array
    {
        return array_values(array_map(static fn(Role $role): string => $role->name, $this->roles()->of($person)));
    }

    /**
     * @return list<string>
     */
    private function people(string $filter): array
    {
        $source = $this->desk()->find('users');
        $query = new GridQuery($source, $source->getGrid(), $filter);
        $this->assertSame([], $query->filter()->problems, $filter);

        return array_map(static fn(Member $member): string => $member->name, array_values($query->rows()->orderBy('name')->get()->all()));
    }

    /**
     * @param array<string, mixed> $input
     */
    private function save(string $resource, ?Model $record, array $input): Model
    {
        $source = $this->desk()->find($resource);

        return (new FormWriter($source->getForm()))->save($record ?? $source->newRecord(), $input);
    }

    /**
     * @return list<string>
     */
    private function offered(): array
    {
        $actions = [Action::make('archive'), DeleteAction::make()];
        $component = new class () {
            use ChangesRecords;

            /**
             * @param list<Action> $actions
             * @return array<Action>
             */
            public function offer(Access $access, Resource $resource, array $actions): array
            {
                return $this->selectionActionsFor($access, $resource, $actions);
            }
        };

        return array_values(array_map(static fn(Action $action): string => $action->getName(), $component->offer(app(Access::class), $this->desk()->find('articles'), $actions)));
    }

    private function remove(Member $person): void
    {
        $source = $this->desk()->find('users');
        $runner = new class () {
            use ChangesRecords;

            public function run(Resource $resource, Model $record): void
            {
                $this->perform($resource, DeleteAction::make(), $record);
            }
        };

        $runner->run($source, $person);
    }

    private function assertProblem(string $field, \Closure $change): void
    {
        try {
            $change();
        } catch (InvalidForm $exception) {
            $this->assertSame([$field], array_keys($exception->errors));

            return;
        }

        $this->fail('The change was accepted.');
    }

    private function assertRefused(\Closure $change): void
    {
        try {
            $change();
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('last administrator', $exception->getMessage());

            return;
        }

        $this->fail('The change was accepted.');
    }
}
