<?php

namespace Doppar\Desk\Pages;

use Doppar\Desk\Dashboard;
use Doppar\Desk\Page;
use Doppar\Desk\Widgets\Widget;

final class PageDashboard extends Dashboard
{
    protected bool $welcome = false;

    /**
     * @param Page $page
     */
    public function __construct(private readonly Page $page) {}

    /**
     * List the cards of the page
     *
     * @return list<Widget>
     */
    public function widgets(): array
    {
        return $this->page->widgets();
    }

    /**
     * List the periods people can pick
     *
     * @return list<string>
     */
    public function periods(): array
    {
        return $this->page->periods();
    }

    /**
     * Get the period to start with
     *
     * @return string
     */
    public function period(): string
    {
        return $this->page->period();
    }
}
