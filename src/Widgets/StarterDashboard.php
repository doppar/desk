<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Dashboard;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Columns\DateColumn;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;

final class StarterDashboard extends Dashboard
{
    private const CARDS = 4;

    /**
     * @param DeskManager $desk
     */
    public function __construct(private readonly DeskManager $desk) {}

    /**
     * List widgets that fit the resources of the application
     *
     * @return list<Widget>
     */
    public function widgets(): array
    {
        $resources = array_values(array_filter(
            $this->desk->visible(),
            fn(Resource $resource): bool => $resource->isInMenu() && $this->desk->isOwn($resource) && $resource->getGrid()->isCounted()
        ));
        $widgets = array_map($this->number(...), array_slice($resources, 0, self::CARDS));
        $first = array_find($resources, $this->isDated(...));

        if ($first !== null) {
            $widgets[] = ChartWidget::make(Words::of(':names over time', ['names' => $first->label()]))->named(Words::untranslated(static fn(): string => "{$first->label()} over time"))->of($first::class)->over('created_at')->width(2);
            $widgets[] = RowsWidget::make(Words::of('Latest :names', ['names' => Words::inside($first->label())]))->named(Words::untranslated(static fn(): string => "Latest {$first->label()}"))->of($first::class)->sort('-created_at')->width(2);
        }

        return $widgets;
    }

    /**
     * Count the rows of a resource, or the new ones when they have a date
     *
     * @param Resource $resource
     * @return NumberWidget
     */
    private function number(Resource $resource): NumberWidget
    {
        return $this->isDated($resource)
            ? NumberWidget::make(Words::of('New :names', ['names' => Words::inside($resource->label())]))->named(Words::untranslated(static fn(): string => "New {$resource->label()}"))->of($resource::class)->over('created_at')->icon($resource->icon())
            : NumberWidget::make($resource->label())->named(Words::untranslated($resource->label(...)))->of($resource::class)->icon($resource->icon());
    }

    /**
     * Determine if the grid shows when a row was created
     *
     * @param Resource $resource
     * @return bool
     */
    private function isDated(Resource $resource): bool
    {
        return ($resource->getGrid()->getColumns()['created_at'] ?? null) instanceof DateColumn;
    }
}
