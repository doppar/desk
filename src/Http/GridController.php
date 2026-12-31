<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Query\Parser;
use Doppar\Desk\Related\RelatedResource;
use Doppar\Desk\Views\ViewStore;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response\JsonResponse;

class GridController extends Controller
{
    /**
     * Get the options of a filter with their counts
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function options(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $query = new GridQuery($source, $source->getGrid(), $this->text($request, 'filter'));

        return $this->json([
            'options' => $query->choices($this->text($request, 'name'), trim($this->text($request, 'search'))),
        ]);
    }

    /**
     * Get the number of rows of every tab
     *
     * @param string $resource
     * @param ViewStore $store
     * @param string $team
     * @return JsonResponse
     */
    public function counts(string $resource, ViewStore $store, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $grid = $source->getGrid();
        $userId = config('desk.saved_views', true) ? $this->access->userId() : null;
        $views = [...$grid->getViews(), ...($userId === null ? [] : $store->all($userId, $source->storageKey()))];

        if (!$grid->isCounted()) {
            return $this->json(['counts' => (object) [], 'deleted' => null]);
        }

        $deleted = $this->desk->deleted($source)?->records()->count();

        if ($views === [] && !$source instanceof RelatedResource) {
            return $this->json(['counts' => (object) [], 'deleted' => $deleted]);
        }

        $counts = ['' => (new GridQuery($source, $grid))->rows()->count()];

        foreach ($views as $name => $view) {
            $query = new GridQuery($source, $grid, $view->getFilter());
            $counts[$name] = $query->filter()->isValid() ? $query->rows()->count() : null;
        }

        return $this->json(['counts' => $counts, 'deleted' => $deleted]);
    }

    /**
     * Get the number of rows that meet a filter
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function count(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $source = $this->resource($resource);
        $grid = $source->getGrid();
        $query = new GridQuery($source, $grid, $this->text($request, 'filter'));

        return $this->json(['count' => $grid->isCounted() && $query->filter()->isValid() ? $query->rows()->count() : null]);
    }

    /**
     * Describe a filter for the filter builder
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function tree(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $this->resource($resource);

        return $this->json(['tree' => (new Parser())->parse($this->text($request, 'filter'))->node?->toArray()]);
    }

    /**
     * Get the question to ask before an action runs on many rows
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function question(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $action = $this->resource($resource)->getGrid()->getActions()[$this->text($request, 'name')] ?? null;

        return $this->json([
            'question' => $action instanceof Action ? $action->question(max(1, (int) $this->text($request, 'count'))) : null,
        ]);
    }
}
