<?php

namespace Doppar\Desk\Support;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Filters\SelectFilter;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Overview\Entry;
use Doppar\Desk\Overview\Overview;
use Doppar\Desk\Page;
use Doppar\Desk\Resource;
use Doppar\Desk\Widgets\Board;

final class Texts
{
    /**
     * @param DeskManager $desk
     */
    public function __construct(private readonly DeskManager $desk) {}

    /**
     * Read every label of the resources, the pages and the dashboard once
     *
     * @return void
     */
    public function read(): void
    {
        foreach ($this->desk->all() as $resource) {
            $this->readResource($resource);

            foreach ($resource->related() as $related) {
                $related->getLabel();
            }
        }

        foreach ($this->desk->allPages() as $page) {
            $this->readPage($page);
        }

        $this->readBoard($this->desk->board());
    }

    /**
     * Read the labels of a resource
     *
     * @param Resource $resource
     * @return void
     */
    private function readResource(Resource $resource): void
    {
        $this->readNames($resource);
        $this->readGrid($resource->getGrid());
        $this->readForm($resource->getForm());
        $this->readOverview($resource->getOverview());
        $resource->abilities();
    }

    /**
     * Read the labels of a page
     *
     * @param Page $page
     * @return void
     */
    private function readPage(Page $page): void
    {
        $this->readNames($page);
        $this->readBoard($this->desk->pageBoard($page));
        $this->readForm($page->hasForm() ? $page->settings()->getForm() : new Form());

        foreach ($page->getButtons() as $button) {
            $button->getLabel();
            $button->getQuestion();
            $this->readForm($button->getForm());
        }

        foreach ($page->getGrids() as $grid) {
            $grid->getLabel();
        }
    }

    /**
     * Read what a resource or a page is called
     *
     * @param Resource|Page $place
     * @return void
     */
    private function readNames(Resource|Page $place): void
    {
        $place->label();
        $place->description();
        Words::of((string) $place->group());

        if ($place instanceof Resource) {
            $place->singular();
        }
    }

    /**
     * Read the labels of a grid
     *
     * @param Grid $grid
     * @return void
     */
    private function readGrid(Grid $grid): void
    {
        $grid->getEmptyText();

        foreach ([...$grid->getColumns(), ...$grid->getDetails()] as $column) {
            $column->getLabel();
            $column->getPlaceholder();
            array_map($column->totalLabel(...), $column->totals());
        }

        foreach ($grid->getFilters() as $filter) {
            $filter->getLabel();

            if ($filter instanceof SelectFilter) {
                $filter->getOptions();
            }
        }

        foreach ($grid->getActions() as $action) {
            $action->getLabel();
            $action->question();
            $action->message(1);
        }

        foreach ($grid->getViews() as $view) {
            $view->getLabel();
        }
    }

    /**
     * Read the labels of the page that shows a row
     *
     * @param Overview $overview
     * @return void
     */
    private function readOverview(Overview $overview): void
    {
        foreach ($overview->getTabs() as $tab) {
            $tab->getLabel();
        }

        foreach ($overview->allBlocks() as $block) {
            $block->getTitle();
            $block->getDescription();
        }

        foreach ($overview->getEntries() as $entry) {
            if ($entry instanceof Entry) {
                $entry->getLabel();
            }
        }
    }

    /**
     * Read the labels of a form
     *
     * @param Form $form
     * @return void
     */
    private function readForm(Form $form): void
    {
        foreach ($form->getSteps() as $step) {
            $step->getTitle();
            $step->getDescription();
        }

        foreach ($form->getSections() as $section) {
            $section->getTitle();
            $section->getDescription();
        }

        foreach ($form->getFields() as $field) {
            foreach ([true, false] as $isNew) {
                $field->html($field->initial(), $isNew);
            }
        }
    }

    /**
     * Read the labels of widgets
     *
     * @param Board $board
     * @return void
     */
    private function readBoard(Board $board): void
    {
        $board->periods();

        foreach ($board->all() as $widget) {
            $widget->getLabel();
            $widget->getDescription();
        }
    }
}
