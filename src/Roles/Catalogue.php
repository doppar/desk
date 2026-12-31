<?php

namespace Doppar\Desk\Roles;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Page;
use Doppar\Desk\Resource;
use Doppar\Desk\Widgets\Board;
use Doppar\Desk\Support\Words;

final class Catalogue
{
    /**
     * @var list<array{slug: string, label: string, icon: string, group: string, abilities: array<string, string>}>|null
     */
    private ?array $entries = null;

    /**
     * @param DeskManager $desk
     */
    public function __construct(private readonly DeskManager $desk) {}

    /**
     * Get the dashboard and every resource with what people can be allowed to do, in the order of the menu
     *
     * @return list<array{slug: string, label: string, icon: string, group: string, abilities: array<string, string>}>
     */
    public function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $resources = [...array_values($this->desk->all()), ...array_values($this->desk->allPages())];
        $groups = array_flip(['', ...array_keys((array) config('desk.groups', []))]);
        usort($resources, static fn(Resource|Page $a, Resource|Page $b): int => [$groups[$a->group() ?? ''] ?? count($groups), $a->group() ?? '', $a->order(), $a->label()]
            <=> [$groups[$b->group() ?? ''] ?? count($groups), $b->group() ?? '', $b->order(), $b->label()]);

        $widgets = $this->desk->board()->abilities();
        $dashboard = $widgets === [] ? [] : [['slug' => Board::SLUG, 'label' => Words::of('Dashboard'), 'icon' => 'grid', 'group' => '', 'abilities' => $widgets]];

        return $this->entries = [...$dashboard, ...array_map(static fn(Resource|Page $resource): array => [
            'slug' => $resource->slug(),
            'label' => $resource->label(),
            'icon' => $resource->icon(),
            'group' => $resource->group() ?? '',
            'abilities' => ['view' => Words::of('View')] + $resource->abilities(),
        ], $resources)];
    }

    /**
     * Get every permission, such as "posts.update"
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        $permissions = [];

        foreach ($this->entries() as $entry) {
            foreach (array_keys($entry['abilities']) as $ability) {
                $permissions[] = "{$entry['slug']}.{$ability}";
            }
        }

        return $permissions;
    }

    /**
     * Keep the permissions that exist, and add that somebody may see what they may change
     *
     * @param list<string> $permissions
     * @return list<string>
     */
    public function complete(array $permissions): array
    {
        $known = array_intersect($this->permissions(), $permissions);
        $seen = array_map(static fn(string $permission): string => substr($permission, 0, (int) strrpos($permission, '.')) . '.view', $known);

        return array_values(array_intersect($this->permissions(), [...$known, ...$seen]));
    }
}
