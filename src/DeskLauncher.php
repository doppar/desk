<?php

namespace Doppar\Desk;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Account\ForgetLanguage;
use Doppar\Desk\Account\Users;
use Doppar\Desk\Ask\Assistant;
use Doppar\Desk\Console\GenerateCommand;
use Doppar\Desk\Console\LearnCommand;
use Doppar\Desk\Console\MakeAdministratorCommand;
use Doppar\Desk\Console\MakeDashboardCommand;
use Doppar\Desk\Console\MakeLanguageCommand;
use Doppar\Desk\Console\MakePageCommand;
use Doppar\Desk\Console\MakeResourceCommand;
use Doppar\Desk\History\ChangeLog;
use Doppar\Desk\Http\AccountController;
use Doppar\Desk\Http\AssetController;
use Doppar\Desk\Http\ButtonController;
use Doppar\Desk\Http\DraftController;
use Doppar\Desk\Http\ExportController;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Http\GuestController;
use Doppar\Desk\Http\HistoryController;
use Doppar\Desk\Http\ImportController;
use Doppar\Desk\Http\InboxController;
use Doppar\Desk\Http\LanguageController;
use Doppar\Desk\Http\MediaController;
use Doppar\Desk\Http\PageController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Http\RelatedController;
use Doppar\Desk\Http\SearchController;
use Doppar\Desk\Http\TeamController;
use Doppar\Desk\Http\WidgetController;
use Doppar\Desk\Meaning\Engine;
use Doppar\Desk\Meaning\Ledger;
use Doppar\Desk\Meaning\Meaning;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Pages\SettingStore;
use Doppar\Desk\Roles\ForgetRoles;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Search\FullText;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Teams\ForgetMembers;
use Doppar\Desk\Teams\Invitations;
use Doppar\Desk\Teams\Teams;
use Doppar\Desk\Views\ViewStore;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Phaseolies\Launchers\ServiceLauncher;

class DeskLauncher extends ServiceLauncher
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfig(__DIR__ . '/../config/desk.php', 'desk');

        $this->app->singleton(Assistant::class, static fn(): Assistant => new Assistant());
        $this->app->singleton(Languages::class, static fn(): Languages => new Languages());
        $this->app->singleton(Roles::class, static fn(): Roles => new Roles());
        $this->app->singleton(Teams::class, static fn(): Teams => new Teams());
        $this->app->singleton(ChangeLog::class, static fn(): ChangeLog => new ChangeLog());
        $this->app->singleton(Meaning::class, static fn(): Meaning => new Meaning(new Engine(), new Ledger()));
        $this->app->singleton(FullText::class, static fn(): FullText => new FullText());
        $this->app->singleton(SettingStore::class, static fn(): SettingStore => new SettingStore());
        $this->app->singleton(ViewStore::class, static fn(): ViewStore => new ViewStore());
        $this->app->bind(Access::class, static function (): Access {
            /** @var Authorizer $guard */
            $guard = app('authorizer.guard');

            return new Access($guard, app(Roles::class));
        });
        $this->app->singleton(DeskManager::class, static fn(): DeskManager => new DeskManager(app(Access::class)));
        $this->app->singleton(MediaLibrary::class, static fn(): MediaLibrary => new MediaLibrary(app(DeskManager::class), app(Access::class)));
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function launch(): void
    {
        $this->loadMigrations(__DIR__ . '/../database/migrations');
        $this->loadViews(__DIR__ . '/../resources/views', 'desk');

        $this->publishes([
            __DIR__ . '/../database/migrations' => schema_path('migrations'),
        ], 'migrations');

        $this->publishes([
            __DIR__ . '/../config/desk.php' => config_path('desk.php'),
        ], 'config');

        $this->commands([GenerateCommand::class, LearnCommand::class, MakeResourceCommand::class, MakeDashboardCommand::class, MakePageCommand::class, MakeLanguageCommand::class, MakeAdministratorCommand::class]);

        $this->followUsers();
        $this->registerRoutes();
    }

    /**
     * Forget the roles and the language of users who are deleted anywhere in the application
     *
     * @return void
     */
    private function followUsers(): void
    {
        $entity = Users::entity();

        if ($entity === null) {
            return;
        }

        HookHandler::register($entity, ['after_deleted' => ForgetLanguage::class]);

        if (config('desk.roles', true)) {
            HookHandler::register($entity, ['after_deleted' => ForgetRoles::class]);
        }

        foreach (app(Teams::class)->isOn() ? [$entity, (string) app(Teams::class)->entity()] : [] as $followed) {
            HookHandler::register($followed, ['after_deleted' => ForgetMembers::class]);
        }
    }

    /**
     * Register the routes of the panel
     *
     * @return void
     */
    private function registerRoutes(): void
    {
        $path = '/' . trim((string) config('desk.path', 'desk'), '/');
        $middleware = array_values((array) config('desk.middleware', []));

        $this->app['route']->get($path . '/assets/{file}', [AssetController::class, 'show']);

        $guests = [
            ['get', '/login', [GuestController::class, 'login']],
            ['post', '/login', [GuestController::class, 'attempt']],
            ['get', '/two-factor', [GuestController::class, 'twoFactor']],
            ['post', '/two-factor', [GuestController::class, 'complete']],
            ['get', '/forgot-password', [GuestController::class, 'forgot']],
            ['post', '/forgot-password', [GuestController::class, 'sendReset']],
            ['get', '/reset-password/{id}/{expires}/{signature}', [GuestController::class, 'reset']],
            ['post', '/reset-password/{id}/{expires}/{signature}', [GuestController::class, 'saveReset']],
            ['get', '/register', [GuestController::class, 'register']],
            ['post', '/register', [GuestController::class, 'store']],
            ['get', '/verify-email', [GuestController::class, 'notice']],
            ['post', '/verify-email', [GuestController::class, 'resend']],
            ['get', '/verify-email/{id}/{expires}/{signature}', [GuestController::class, 'verify']],
            ['post', '/logout', [GuestController::class, 'logout']],
            ['post', '/language', [LanguageController::class, 'update']],
        ];

        if (app(Teams::class)->isOn()) {
            $guests[] = ['get', '/' . Invitations::PATH . '/{id}/{token}', [TeamController::class, 'invitation']];
            $guests[] = ['post', '/' . Invitations::PATH . '/{id}/{token}', [TeamController::class, 'join']];
        }

        $open = array_values(array_filter($middleware, static fn(mixed $name): bool => !is_string($name) || !str_starts_with($name, 'auth')));
        $this->addRoutes($path, $guests, $open);

        $routes = [
            ['get', '/account', [AccountController::class, 'show']],
            ['post', '/account', [AccountController::class, 'update']],
            ['post', '/account/password', [AccountController::class, 'password']],
            ['post', '/account/devices', [AccountController::class, 'devices']],
            ['post', '/account/two-factor/{step}', [AccountController::class, 'twoFactor']],
            ['get', '/inbox', [InboxController::class, 'index']],
            ['get', '/inbox/state', [InboxController::class, 'state']],
            ['post', '/inbox/read', [InboxController::class, 'markAll']],
            ['post', '/inbox/clear', [InboxController::class, 'clear']],
            ['post', '/inbox/{id}', [InboxController::class, 'mark']],
            ['post', '/inbox/{id}/delete', [InboxController::class, 'destroy']],
            ['get', '/search', [SearchController::class, 'index']],
            ['get', '/search/rows', [SearchController::class, 'rows']],
            ['get', '', [PageController::class, 'home']],
            ['get', '/dashboard/{widget}', [WidgetController::class, 'show']],
            ['get', '/{resource}', [PageController::class, 'show']],
            ['get', '/{resource}/widgets/{widget}', [WidgetController::class, 'ofPage']],
            ['get', '/{resource}/grid/{name}', [PageController::class, 'grid']],
            ['get', '/{resource}/button/{name}', [ButtonController::class, 'show']],
            ['post', '/{resource}/button/{name}', [ButtonController::class, 'run']],
            ['get', '/{resource}/options', [GridController::class, 'options']],
            ['get', '/{resource}/counts', [GridController::class, 'counts']],
            ['get', '/{resource}/count', [GridController::class, 'count']],
            ['get', '/{resource}/tree', [GridController::class, 'tree']],
            ['post', '/{resource}/ask', [GridController::class, 'ask']],
            ['get', '/{resource}/question', [GridController::class, 'question']],
            ['post', '/{resource}/export', [ExportController::class, 'store']],
            ['get', '/{resource}/import', [ImportController::class, 'example']],
            ['post', '/{resource}/import', [ImportController::class, 'store']],
            ['post', '/{resource}/import/{token}', [ImportController::class, 'update']],
            ['get', '/{resource}/import/{token}', [ImportController::class, 'problems']],
            ['get', '/{resource}/files', [MediaController::class, 'index']],
            ['post', '/{resource}/files', [MediaController::class, 'store']],
            ['post', '/{resource}/files/move', [MediaController::class, 'move']],
            ['post', '/{resource}/files/delete', [MediaController::class, 'destroy']],
            ['get', '/{resource}/files/{id}', [MediaController::class, 'show']],
            ['post', '/{resource}/files/{id}', [MediaController::class, 'update']],
            ['get', '/{resource}/files/{id}/content', [MediaController::class, 'content']],
            ['get', '/{resource}/attach', [RelatedController::class, 'show']],
            ['post', '/{resource}/attach', [RelatedController::class, 'store']],
            ['get', '/{resource}/attach/choices', [RelatedController::class, 'choices']],
            ['get', '/{resource}/choices', [RecordController::class, 'choices']],
            ['post', '/{resource}/upload', [RecordController::class, 'upload']],
            ['get', '/{resource}/create', [RecordController::class, 'create']],
            ['post', '/{resource}/create', [RecordController::class, 'store']],
            ['post', '/{resource}/check', [RecordController::class, 'check']],
            ['post', '/{resource}/draft', [DraftController::class, 'store']],
            ['post', '/{resource}/draft/delete', [DraftController::class, 'destroy']],
            ['get', '/{resource}/draft/file', [DraftController::class, 'file']],
            ['get', '/{resource}/record/{key}', [RecordController::class, 'show']],
            ['post', '/{resource}/record/{key}', [RecordController::class, 'update']],
            ['get', '/{resource}/record/{key}/edit', [RecordController::class, 'edit']],
            ['get', '/{resource}/record/{key}/duplicate', [RecordController::class, 'duplicate']],
            ['post', '/{resource}/record/{key}/duplicate', [RecordController::class, 'storeCopy']],
            ['get', '/{resource}/record/{key}/file', [RecordController::class, 'file']],
            ['post', '/{resource}/record/{key}/run', [RecordController::class, 'run']],
            ['get', '/{resource}/record/{key}/history', [HistoryController::class, 'show']],
            ['post', '/{resource}/record/{key}/undo', [HistoryController::class, 'undo']],
        ];

        if (app(Teams::class)->isOn()) {
            $this->addRoutes($path, [
                ['get', '/new-team', [TeamController::class, 'create']],
                ['post', '/new-team', [TeamController::class, 'store']],
                ['get', '/' . Teams::PATH . '/{team}/switch', [TeamController::class, 'index']],
            ], $middleware);
            $this->addRoutes("{$path}/" . Teams::PATH . '/{team}', $routes, $middleware);
        }

        $this->addRoutes($path, $routes, $middleware);
    }

    /**
     * Add routes under the path of the panel
     *
     * @param string $path
     * @param list<array{0: string, 1: string, 2: array{0: class-string, 1: string}}> $routes
     * @param list<mixed> $middleware
     * @return void
     */
    private function addRoutes(string $path, array $routes, array $middleware): void
    {
        foreach ($routes as [$method, $uri, $action]) {
            $route = $this->app['route']->{$method}($path . $uri, $action);

            if ($middleware !== []) {
                $route->middleware($middleware);
            }
        }
    }
}
