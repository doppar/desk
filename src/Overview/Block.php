<?php

namespace Doppar\Desk\Overview;

use Doppar\Desk\Support\Words;

class Block
{
    protected ?string $description = null;

    protected bool $aside = false;

    protected ?int $columns = null;

    /**
     * @var list<Entry|string>
     */
    protected array $entries = [];

    /**
     * @param string $title
     */
    final public function __construct(protected string $title = '') {}

    /**
     * Create a block of values
     *
     * @param string $title
     * @return static
     */
    public static function make(string $title = ''): static
    {
        return new static($title);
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
     * Put the block beside the others
     *
     * @param bool $aside
     * @return static
     */
    public function aside(bool $aside = true): static
    {
        $this->aside = $aside;

        return $this;
    }

    /**
     * Set how many values stand next to each other
     *
     * @param int $columns
     * @return static
     */
    public function columns(int $columns): static
    {
        if ($columns < 1 || $columns > 4) {
            throw new \InvalidArgumentException("A block has 1 to 4 columns, not {$columns}.");
        }

        $this->columns = $columns;

        return $this;
    }

    /**
     * List the values: columns, fields, or the names of those that the grid and the form have already
     *
     * @param list<Entry|string> $entries
     * @return static
     */
    public function entries(array $entries): static
    {
        $this->entries = $entries;

        return $this;
    }

    /**
     * Get the title
     *
     * @return string
     */
    public function getTitle(): string
    {
        return $this->title === '' ? '' : Words::of($this->title);
    }

    /**
     * Get the line under the title
     *
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description === null ? '' : Words::of($this->description);
    }

    /**
     * Determine if the block stands beside the others
     *
     * @return bool
     */
    public function isAside(): bool
    {
        return $this->aside;
    }

    /**
     * Get how many values stand next to each other
     *
     * @return int
     */
    public function getColumns(): int
    {
        return $this->columns ?? ($this->aside ? 1 : 2);
    }

    /**
     * Get the values
     *
     * @return list<Entry|string>
     */
    public function getEntries(): array
    {
        return $this->entries;
    }
}
