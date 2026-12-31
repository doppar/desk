<?php

namespace Doppar\Desk\Pages;

use Doppar\Desk\Resource;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

class PageGrid
{
    protected ?string $label = null;

    protected ?string $name = null;

    protected string $filter = '';

    protected string $sort = '';

    /**
     * @param class-string<Resource> $resource
     */
    final public function __construct(protected string $resource) {}

    /**
     * Show the grid of a resource on a page
     *
     * @param class-string<Resource> $resource
     * @return static
     */
    public static function make(string $resource): static
    {
        return new static($resource);
    }

    /**
     * Set the text on the tab
     *
     * @param string $label
     * @return static
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Set the name in the address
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
     * Set the filter the grid opens with
     *
     * @param string $filter
     * @return static
     */
    public function filter(string $filter): static
    {
        $this->filter = $filter;

        return $this;
    }

    /**
     * Set the order the grid opens with
     *
     * @param string $sort
     * @return static
     */
    public function sort(string $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    /**
     * Get the name in the address
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->name ?? (Text::slug($this->label ?? '') ?: Text::slug(Text::headline(preg_replace('/Resource$/', '', class_basename($this->resource)) ?? '')));
    }

    /**
     * Get the text on the tab
     *
     * @return string|null
     */
    public function getLabel(): ?string
    {
        return $this->label === null ? null : Words::of($this->label);
    }

    /**
     * Get the class of the resource
     *
     * @return class-string<Resource>
     */
    public function getResource(): string
    {
        return $this->resource;
    }

    /**
     * Get the filter the grid opens with
     *
     * @return string
     */
    public function getFilter(): string
    {
        return $this->filter;
    }

    /**
     * Get the order the grid opens with
     *
     * @return string
     */
    public function getSort(): string
    {
        return $this->sort;
    }
}
