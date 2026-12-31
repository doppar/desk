<?php

namespace Doppar\Desk\Widgets;

use Closure;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

abstract class Widget
{
    use HasLabel;

    protected string $name;

    protected ?string $description = null;

    protected ?string $icon = null;

    protected int $width = 1;

    protected int $refresh = 0;

    protected int $remember = 0;

    protected ?Closure $visible = null;

    /**
     * @param string $title
     */
    final public function __construct(string $title)
    {
        $this->label = $title;
        $this->name = Text::slug($title);

        if ($this->name === '') {
            throw new \LogicException('A widget needs a title with letters or numbers.');
        }
    }

    /**
     * Create a widget with the title people see
     *
     * @param string $title
     * @return static
     */
    public static function make(string $title): static
    {
        return new static($title);
    }

    /**
     * Set the name in addresses and permissions, which otherwise follows the title
     *
     * @param string $name
     * @return static
     */
    public function named(string $name): static
    {
        $this->name = Text::slug($name) ?: $this->name;

        return $this;
    }

    /**
     * Set the line under the title
     *
     * @param string $description
     * @return static
     */
    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Set the icon beside the title
     *
     * @param string $icon
     * @return static
     */
    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Set how many of the four columns the widget takes on a wide screen
     *
     * @param int $columns
     * @return static
     */
    public function width(int $columns): static
    {
        $this->width = max(1, min(4, $columns));

        return $this;
    }

    /**
     * Read the widget again after this many seconds, for as long as the page is open
     *
     * @param int $seconds
     * @return static
     */
    public function refresh(int $seconds): static
    {
        $this->refresh = max(0, $seconds);

        return $this;
    }

    /**
     * Keep the result in the cache for this many seconds, for each person apart
     *
     * @param int $seconds
     * @return static
     */
    public function remember(int $seconds): static
    {
        $this->remember = max(0, $seconds);

        return $this;
    }

    /**
     * Decide who sees the widget
     *
     * @param Closure(object|null): bool $visible
     * @return static
     */
    public function visible(Closure $visible): static
    {
        $this->visible = $visible;

        return $this;
    }

    /**
     * Get the line under the title
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->description === null ? null : Words::of($this->description);
    }

    /**
     * Get the icon beside the title
     *
     * @return string|null
     */
    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * Get how many columns the widget takes
     *
     * @return int
     */
    public function getWidth(): int
    {
        return $this->width;
    }

    /**
     * Get after how many seconds the widget is read again
     *
     * @return int
     */
    public function getRefresh(): int
    {
        return $this->refresh;
    }

    /**
     * Get for how many seconds the result is kept
     *
     * @return int
     */
    public function getRemember(): int
    {
        return $this->remember;
    }

    /**
     * Determine if somebody may see the widget, after the access rules were asked
     *
     * @param object|null $user
     * @return bool
     */
    public function isVisibleFor(?object $user): bool
    {
        return $this->visible === null || (bool) ($this->visible)($user);
    }

    /**
     * Get the resource whose rows the widget shows
     *
     * @param DeskManager $desk
     * @return Resource|null
     */
    public function resource(DeskManager $desk): ?Resource
    {
        return null;
    }

    /**
     * Determine if the widget follows the period of the dashboard
     *
     * @return bool
     */
    abstract public function isDated(): bool;

    /**
     * Get the kind of widget for the browser
     *
     * @return string
     */
    abstract public function kind(): string;

    /**
     * Get what the widget shows
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    abstract public function data(Scope $scope): array;

    /**
     * Determine if a callback asks for the period
     *
     * @param Closure|null $callback
     * @return bool
     */
    protected function wantsPeriod(?Closure $callback): bool
    {
        return $callback !== null && (new \ReflectionFunction($callback))->getNumberOfParameters() > 0;
    }
}
