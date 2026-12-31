<?php

namespace Doppar\Desk\History;

final class History
{
    private bool $enabled = true;

    private bool $undoable = true;

    private ?int $days = null;

    /**
     * @var list<string>
     */
    private array $except = [];

    /**
     * @var array<string, string>
     */
    private array $also = [];

    /**
     * Keep what people change, or nothing at all
     *
     * @param bool $enabled
     * @return static
     */
    public function enabled(bool $enabled = true): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    /**
     * Let people put earlier values back
     *
     * @param bool $undoable
     * @return static
     */
    public function undoable(bool $undoable = true): static
    {
        $this->undoable = $undoable;

        return $this;
    }

    /**
     * Leave fields out of the history
     *
     * @param list<string> $fields
     * @return static
     */
    public function except(array $fields): static
    {
        $this->except = $fields;

        return $this;
    }

    /**
     * Follow columns that are in neither the form nor the grid, with the text to show for each
     *
     * @param array<string, string> $columns
     * @return static
     */
    public function also(array $columns): static
    {
        $this->also = $columns;

        return $this;
    }

    /**
     * Set how many days the changes are kept, where 0 keeps them forever
     *
     * @param int $days
     * @return static
     */
    public function keep(int $days): static
    {
        $this->days = $days;

        return $this;
    }

    /**
     * Determine if changes are kept
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Determine if people can put earlier values back
     *
     * @return bool
     */
    public function isUndoable(): bool
    {
        return $this->undoable;
    }

    /**
     * Get the fields that are left out
     *
     * @return list<string>
     */
    public function getExcept(): array
    {
        return $this->except;
    }

    /**
     * Get the columns that are followed as well
     *
     * @return array<string, string>
     */
    public function getAlso(): array
    {
        return $this->also;
    }

    /**
     * Get how many days the changes are kept
     *
     * @return int
     */
    public function getDays(): int
    {
        return max(0, $this->days ?? (int) config('desk.history.days', 365));
    }
}
