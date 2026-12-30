<?php

namespace Doppar\Desk;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Console\MakeResourceCommand;
use Doppar\Desk\Http\AssetController;
use Doppar\Desk\Http\GridController;
use Doppar\Desk\Http\PageController;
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
            '' => [PageController::class, 'home'],
            '/{resource}' => [PageController::class, 'show'],
            '/{resource}/options' => [GridController::class, 'options'],
            '/{resource}/counts' => [GridController::class, 'counts'],
            '/{resource}/count' => [GridController::class, 'count'],
            '/{resource}/tree' => [GridController::class, 'tree'],
            '/{resource}/question' => [GridController::class, 'question'],
        ];

        foreach ($routes as $uri => $action) {
            $route = $this->app['route']->get($path . $uri, $action);

            if ($middleware !== []) {
                $route->middleware($middleware);
            }
        }
    }
}
