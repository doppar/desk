<?php

namespace Doppar\Desk\Search;

use Doppar\Compass\CompassManager;
use Doppar\Compass\Drivers\NullDriver;
use Doppar\Compass\Indexing\SearchIndex;
use Doppar\Compass\Search\Filter;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Teams\Boundary;

final class FullText
{
    /**
     * @var array<string, TextSearch>
     */
    private array $searches = [];

    /**
     * Get the full-text search of a grid, or nothing when it looks in its columns
     *
     * @param Resource $resource
     * @param Grid $grid
     * @return TextSearch|null
     */
    public function of(Resource $resource, Grid $grid): ?TextSearch
    {
        if (!$grid->isFullText()) {
            return null;
        }

        $entity = $resource->newEntity();

        if (!class_exists(CompassManager::class)) {
            throw new \LogicException('Full-text search needs an extra package. Run "composer require doppar/compass".');
        }

        if (!SearchIndex::isSearchable($entity::class)) {
            throw new \LogicException('The entity [' . $entity::class . '] needs the Searchable trait of Doppar Compass for a full-text search.');
        }

        $driver = app(CompassManager::class)->driver();

        if ($driver instanceof NullDriver) {
            return null;
        }

        $index = SearchIndex::for($entity);
        $owner = app(Boundary::class)->ownerFor($entity, $resource);
        $field = $owner === null ? null : ($index->fields[$owner['column']] ?? null);
        $filters = $owner !== null && $field?->filterable === true ? [new Filter($field, '=', $owner['value'])] : [];
        $place = serialize([$entity::class, $filters === [] ? null : (string) $owner['value']]);

        return $this->searches[$place] ??= new TextSearch($driver, $index, $filters);
    }
}
