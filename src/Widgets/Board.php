<?php

namespace Doppar\Desk\Widgets;

use Doppar\Desk\Dashboard;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Languages;
use Doppar\Desk\Support\Period;
use Doppar\Desk\Teams\Teams;

final class Board
{
    public const SLUG = 'dashboard';

    /**
     * @var array<string, Widget>|null
     */
    private ?array $widgets = null;

    /**
     * @param Dashboard|null $dashboard
     * @param DeskManager $desk
     * @param Access $access
     * @param string $slug
     */
    public function __construct(
        private readonly ?Dashboard $dashboard,
        private readonly DeskManager $desk,
        private readonly Access $access,
        private readonly string $slug = self::SLUG,
    ) {}

    /**
     * Get every widget by its name
     *
     * @return array<string, Widget>
     */
    public function all(): array
    {
        if ($this->widgets !== null) {
            return $this->widgets;
        }

        $widgets = [];

        foreach ($this->dashboard?->widgets() ?? [] as $widget) {
            if (isset($widgets[$widget->getName()])) {
                throw new \LogicException("The {$this->slug} page has two widgets with the name \"{$widget->getName()}\". Give one of them another with named().");
            }

            $widgets[$widget->getName()] = $widget;
        }

        return $this->widgets = $widgets;
    }

    /**
     * Get the widgets the current user may see
     *
     * @return array<string, Widget>
     */
    public function visible(): array
    {
        return array_filter($this->all(), $this->allows(...));
    }

    /**
     * Find a widget the current user may see
     *
     * @param string $name
     * @return Widget|null
     */
    public function find(string $name): ?Widget
    {
        $widget = $this->all()[$name] ?? null;

        return $widget !== null && $this->allows($widget) ? $widget : null;
    }

    /**
     * List the widgets that no resource protects, which a role can allow one by one
     *
     * @return array<string, string>
     */
    public function abilities(): array
    {
        return array_map(
            static fn(Widget $widget): string => $widget->getLabel(),
            array_filter($this->all(), fn(Widget $widget): bool => $widget->resource($this->desk) === null)
        );
    }

    /**
     * Determine if the cards about the account and the panel show above the widgets
     *
     * @return bool
     */
    public function hasWelcome(): bool
    {
        return $this->dashboard?->hasWelcome() ?? true;
    }

    /**
     * Get the periods to pick from
     *
     * @return array<string, string>
     */
    public function periods(): array
    {
        $periods = [];

        foreach ($this->dashboard?->periods() ?? [] as $period) {
            if (Period::parse($period) === null) {
                throw new \LogicException("The {$this->slug} page has a period \"{$period}\" that cannot be read. Write it like last-30-days, this-month or 2026.");
            }

            $periods[$period] = Period::label($period);
        }

        return $periods;
    }

    /**
     * Get the period to show, which is the usual one unless another one from the list is asked for
     *
     * @param string $wanted
     * @return string
     */
    public function period(string $wanted = ''): string
    {
        $periods = $this->periods();
        $usual = $this->dashboard?->period() ?? '';

        return match (true) {
            isset($periods[$wanted]) => $wanted,
            isset($periods[$usual]) || $periods === [] => $usual,
            default => (string) array_key_first($periods),
        };
    }

    /**
     * Get what a widget shows
     *
     * @param Widget $widget
     * @param string $period
     * @return array<string, mixed>
     */
    public function data(Widget $widget, string $period): array
    {
        $read = fn(): array => $widget->data(new Scope($this->desk, $this->access, $period));

        if ($widget->getRemember() === 0) {
            return $read();
        }

        $parts = [$this->slug, $this->access->userId(), $widget->getName(), $widget->isDated() ? $period . date('Y-m-d') : '', app(Languages::class)->current(), app(Teams::class)->current()?->getKey()];

        return (array) cache()->stash('desk-widget-' . md5(serialize($parts)), $widget->getRemember(), $read);
    }

    /**
     * Determine if the current user may see a widget
     *
     * @param Widget $widget
     * @return bool
     */
    private function allows(Widget $widget): bool
    {
        $resource = $widget->resource($this->desk);
        $isAllowed = $resource === null
            ? $this->access->allowsAbility($this->slug === self::SLUG ? self::SLUG . ".{$widget->getName()}" : "{$this->slug}.view")
            : $this->access->allows($resource, 'view');

        return $isAllowed && $widget->isVisibleFor($this->access->user());
    }
}
