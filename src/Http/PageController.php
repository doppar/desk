<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Media\MediaLibrary;
use Doppar\Desk\Media\MediaResource;
use Doppar\Desk\Resource;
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
        $hasOwn = array_any($this->desk->all(), static fn(Resource $resource): bool => !$resource instanceof MediaResource);
        $first = !$hasOwn || $this->desk->menu() === [] ? null : array_values($this->desk->menu())[0][0];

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

        if ($source instanceof MediaResource) {
            return $this->media($source);
        }

        $grid = $source->getGrid();
        $form = $source->getForm();

        return $this->page('desk::resource', [
            'title' => $source->label(),
            'source' => $source,
            'form' => $form,
            'schema' => [
                'modal' => $form->getModal() !== null,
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
