<?php

namespace Doppar\Desk\Widgets;

use Closure;

class ViewWidget extends Widget
{
    protected ?string $view = null;

    /**
     * @var Closure|array<string, mixed>
     */
    protected Closure|array $with = [];

    /**
     * Show a view of the application, with data from a list or a callback
     *
     * @param string $view
     * @param Closure|array<string, mixed> $data
     * @return static
     */
    public function view(string $view, Closure|array $data = []): static
    {
        $this->view = $view;
        $this->with = $data;

        return $this;
    }

    /**
     * Determine if the widget follows the period of the dashboard
     *
     * @return bool
     */
    public function isDated(): bool
    {
        return $this->with instanceof Closure && $this->wantsPeriod($this->with);
    }

    /**
     * Get the kind of widget for the browser
     *
     * @return string
     */
    public function kind(): string
    {
        return 'view';
    }

    /**
     * Get what the widget shows
     *
     * @param Scope $scope
     * @return array<string, mixed>
     */
    public function data(Scope $scope): array
    {
        if ($this->view === null) {
            throw new \LogicException("The widget \"{$this->getLabel()}\" shows nothing yet. Name its view with view().");
        }

        $data = match (true) {
            is_array($this->with) => $this->with,
            $this->isDated() => (array) ($this->with)($scope->period),
            default => (array) ($this->with)(),
        };

        return ['html' => (string) view($this->view, $data)->getBody(), 'url' => null];
    }
}
