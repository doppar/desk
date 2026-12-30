<?php

namespace Doppar\Desk;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Console\MakeResourceCommand;
use Doppar\Desk\Http\AssetController;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Http\MediaController;
use Doppar\Desk\Http\PageController;
use Doppar\Desk\Http\RecordController;
use Doppar\Desk\Http\RelatedController;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Views\ViewStore;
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

        $this->app->singleton(ViewStore::class, static fn(): ViewStore => new ViewStore());
        $this->app->bind(Access::class, static function (): Access {
            /** @var Authorizer $guard */
            $guard = app('authorizer.guard');

            return new Access($guard);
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

        $this->commands([MakeResourceCommand::class]);

        $this->registerRoutes();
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

        $routes = [
            ['get', '', [PageController::class, 'home']],
            ['get', '/{resource}', [PageController::class, 'show']],
            ['get', '/{resource}/options', [GridController::class, 'options']],
            ['get', '/{resource}/counts', [GridController::class, 'counts']],
            ['get', '/{resource}/count', [GridController::class, 'count']],
            ['get', '/{resource}/tree', [GridController::class, 'tree']],
            ['get', '/{resource}/question', [GridController::class, 'question']],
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
            ['get', '/{resource}/record/{key}', [RecordController::class, 'show']],
            ['post', '/{resource}/record/{key}', [RecordController::class, 'update']],
            ['get', '/{resource}/record/{key}/file', [RecordController::class, 'file']],
            ['post', '/{resource}/record/{key}/run', [RecordController::class, 'run']],
        ];

        foreach ($routes as [$method, $uri, $action]) {
            $route = $this->app['route']->{$method}($path . $uri, $action);

            if ($middleware !== []) {
                $route->middleware($middleware);
            }
        }
    }
}
