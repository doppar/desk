<?php

namespace Doppar\Desk\Http;

use Composer\InstalledVersions;
use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\RoleResource;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Widgets\Board;
use Doppar\Desk\Widgets\Widget;
use Doppar\Ripple\Facade\Ripple;
use Phaseolies\Application;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;

class PageController extends Controller
{
    /**
     * Show the dashboard
     *
     * @param Request $request
     * @return Response
     */
    public function home(Request $request): Response
    {
        $this->authorize();
        $board = $this->desk->board();
        $widgets = $board->visible();
        $period = $board->period($this->text($request, 'period'));

        return $this->page('desk::dashboard', [
            'title' => 'Dashboard',
            'isHome' => true,
            'widgets' => $widgets,
            'periods' => array_any($widgets, static fn(Widget $widget): bool => $widget->isDated()) ? $board->periods() : [],
            'period' => $period,
            'hasWelcome' => $board->hasWelcome() || $widgets === [],
            'schema' => ['url' => $this->desk->url(Board::SLUG), 'period' => $period],
            'isNew' => !$this->desk->hasOwnResources(),
            'isShut' => app(Roles::class)->isActive() && $this->desk->visible() === [],
            'release' => $this->release(),
        ]);
    }

    /**
     * Show the grid of a resource
     *
     * @param Request $request
     * @param string $resource
     * @return Response|JsonResponse
     */
    public function show(Request $request, string $resource): Response|JsonResponse
    {
        $source = $this->resource($resource);

        if ($source instanceof MediaResource) {
            return $this->media($source);
        }

        if ($source instanceof RoleResource && !app(Roles::class)->isActive()) {
            return $this->page('desk::roles', ['title' => $source->label(), 'source' => $source]);
        }

        if ($source instanceof RelatedResource && $this->text($request, 'part') !== '') {
            return $this->json([
                'html' => Ripple::mount(GridComponent::class, ['resource' => $source->path(), 'embedded' => true]),
                'schema' => $this->gridSchema($source),
            ]);
        }

        return $this->page('desk::resource', [
            'title' => $source->label(),
            'source' => $source,
            'form' => $source->getForm(),
            'schema' => $this->gridSchema($source),
        ]);
    }

    /**
     * Show the media library
     *
     * @param MediaResource $source
     * @return Response
     */
    private function media(MediaResource $source): Response
    {
        $library = app(MediaLibrary::class);

        return $this->page('desk::media', [
            'title' => $source->label(),
            'source' => $source,
            'isReady' => $library->isReady(),
            'schema' => ['url' => $this->desk->url($source->slug()), 'library' => $library->describe()],
        ]);
    }

    /**
     * Describe the versions of the panel and the framework
     *
     * @return string
     */
    private function release(): string
    {
        $isInstalled = InstalledVersions::isInstalled('doppar/desk');
        $version = $isInstalled ? ltrim((string) InstalledVersions::getPrettyVersion('doppar/desk'), 'v') : '';
        $framework = 'Doppar v' . Application::VERSION;

        return preg_match('/^\d+\.\d/', $version) === 1 ? "v{$version} on {$framework}" : "Runs on {$framework}";
    }
}
