<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Filter;
use Phaseolies\Http\Response;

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
        $first = $this->desk->menu() === [] ? null : array_values($this->desk->menu())[0][0];

        return $first === null
            ? $this->page('desk::empty', ['title' => 'Welcome'])
            : redirect($this->desk->url($first->slug()));
    }

    /**
     * Show the grid of a resource
     *
     * @param string $resource
     * @return Response
     */
    public function show(string $resource): Response
    {
        $source = $this->resource($resource);
        $grid = $source->getGrid();

        return $this->page('desk::resource', [
            'title' => $source->label(),
            'source' => $source,
            'schema' => [
                'url' => $this->desk->url($source->slug()),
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
                'actions' => array_map(static fn(Action $action): array => [
                    'one' => $action->question(1),
                    'label' => $action->getLabel(),
                    'danger' => $action->isDanger(),
                ], $grid->getActions()),
            ],
        ]);
    }

    /**
     * Show a page of the panel
     *
     * @param string $view
     * @param array<string, mixed> $data
     * @return Response
     */
    private function page(string $view, array $data): Response
    {
        return view($view, [
            'desk' => $this->desk,
            'source' => null,
            'user' => $this->access->userName(),
            'version' => AssetController::version(),
            ...$data,
        ], [
            'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'DENY',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
