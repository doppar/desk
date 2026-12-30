<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Components\GridComponent;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Ripple\Facade\Ripple;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;

class PageController extends Controller
{
    /**
     * Open the first resource
     *
     * @return mixed
     */
    public function home(): mixed
    {
        $this->authorize();
        $hasOwn = array_any($this->desk->all(), static fn(Resource $resource): bool => !$resource instanceof MediaResource);
        $first = !$hasOwn || $this->desk->menu() === [] ? null : array_values($this->desk->menu())[0][0];

        return $first === null
            ? $this->page('desk::empty', ['title' => 'Welcome'])
            : redirect($this->desk->url($first->slug()));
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
}
