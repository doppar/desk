<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Files\FileType;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\Stream\BinaryFileResponse;

abstract class Controller
{
    /**
     * @param DeskManager $desk
     * @param Access $access
     */
    public function __construct(
        protected readonly DeskManager $desk,
        protected readonly Access $access,
    ) {}

    /**
     * Stop when the current user may not open the panel
     *
     * @return void
     */
    protected function authorize(): void
    {
        if (!$this->access->canOpen()) {
            abort(403, 'You do not have access to this page.');
        }
    }

    /**
     * Get a resource that the current user may open
     *
     * @param string $slug
     * @return Resource
     */
    protected function resource(string $slug): Resource
    {
        $this->authorize();
        $resource = $this->desk->findOrAbort($slug);

        if (!$this->access->allows($resource, 'view')) {
            abort(403, 'You do not have access to this page.');
        }

        return $resource;
    }

    /**
     * Show a page of the panel
     *
     * @param string $view
     * @param array<string, mixed> $data
     * @return Response
     */
    protected function page(string $view, array $data): Response
    {
        return view($view, [
            'desk' => $this->desk,
            'source' => null,
            'parent' => ($data['source'] ?? null) instanceof RelatedResource ? $data['source']->parent() : null,
            'user' => $this->access->userName(),
            'version' => AssetController::version(),
            ...$data,
        ], [
            'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'DENY',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * Describe the grid of a resource for the browser
     *
     * @param Resource $source
     * @return array<string, mixed>
     */
    protected function gridSchema(Resource $source): array
    {
        $grid = $source->getGrid();

        return [
            'modal' => $source->getForm()->getModal() !== null,
            'pages' => $source->related() !== [],
            'url' => $this->desk->resourceUrl($source),
            'key' => $source->storageKey(),
            'searchable' => $grid->getSearchable() !== [],
            'counted' => $grid->isCounted(),
            'limit' => $this->desk->selectionLimit(),
            'filters' => array_values(array_map(static fn(Filter $filter): array => $filter->toArray(), $grid->getFilters())),
            'columns' => array_values(array_map(static fn(Column $column): array => [
                'name' => $column->getName(),
                'label' => $column->getLabel(),
                'hidden' => $column->isHidden(),
                'sortable' => $column->isSortable(),
                'filter' => $column->filter()?->getName(),
                'icon' => $column->icon(),
            ], $grid->getColumns())),
            'actions' => (object) array_map(static fn(Action $action): array => [
                'one' => $action->question(1),
                'label' => $action->getLabel(),
                'danger' => $action->isDanger(),
            ], $grid->getActions()),
        ];
    }

    /**
     * Get text from the address
     *
     * @param Request $request
     * @param string $name
     * @return string
     */
    protected function text(Request $request, string $name): string
    {
        $value = $request->query->all()[$name] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Send a private file
     *
     * @param string $path
     * @return BinaryFileResponse
     */
    protected function fileResponse(string $path): BinaryFileResponse
    {
        $isShown = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), [...FileType::IMAGES, 'pdf'], true);

        return new BinaryFileResponse($path, 200, [
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ], false, $isShown ? 'inline' : 'attachment');
    }

    /**
     * Send data that is never cached
     *
     * @param array<string, mixed> $data
     * @param int $status
     * @return JsonResponse
     */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store, private']);
    }
}
