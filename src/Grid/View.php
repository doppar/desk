<?php

namespace Doppar\Desk\Grid;

use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Support\Text;

final class View
{
    use HasLabel;

    private string $filter = '';

    private string $sort = '';

    private ?int $id = null;

    /**
     * @param string $name
     */
    public function __construct(private string $name)
    {
        $this->label = $name;
        $this->name = Text::slug($name);
    }

    /**
     * Create a view, which is a tab above the grid
     *
     * @param string $label
     * @return self
     */
    public static function make(string $label): self
    {
        return new self($label);
    }

    /**
     * Create a view that somebody saved
     *
     * @param int $id
     * @param string $label
     * @return self
     */
    public static function saved(int $id, string $label): self
    {
        $view = new self($label);
        $view->id = $id;
        $view->name = "my-{$id}";

        return $view;
    }

    /**
     * Set the filter, written as it is typed in the grid
     *
     * @param string $filter
     * @return self
     */
    public function filter(string $filter): self
    {
        $this->filter = $filter;

        return $this;
    }

    /**
     * Set the column to sort by, with a minus in front for the highest first
     *
     * @param string $sort
     * @return self
     */
    public function sort(string $sort): self
    {
        $this->sort = $sort;

        return $this;
    }

    /**
     * Get the filter
     *
     * @return string
     */
    public function getFilter(): string
    {
        return $this->filter;
    }

    /**
     * Get the column to sort by
     *
     * @return string
     */
    public function getSort(): string
    {
        return $this->sort;
    }

    /**
     * Get the key of a view that somebody saved
     *
     * @return int|null
     */
    public function id(): ?int
    {
        return $this->id;
    }
}
