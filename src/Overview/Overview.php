<?php

namespace Doppar\Desk\Overview;

use Doppar\Desk\Support\Text;

class Overview
{
    /**
     * @var list<Block>
     */
    protected array $blocks = [];

    /**
     * @var array<string, Tab>
     */
    protected array $tabs = [];

    /**
     * Set the blocks that always show
     *
     * @param list<Block> $blocks
     * @return static
     */
    public function blocks(array $blocks): static
    {
        $this->blocks = $blocks;

        return $this;
    }

    /**
     * Add a tab with blocks of its own under the others
     *
     * @param string $label
     * @param list<Block> $blocks
     * @param string|null $icon
     * @return static
     */
    public function tab(string $label, array $blocks, ?string $icon = null): static
    {
        $this->tabs[Text::slug($label)] = new Tab($label, $blocks, $icon);

        return $this;
    }

    /**
     * Get the blocks that always show
     *
     * @return list<Block>
     */
    public function getBlocks(): array
    {
        return $this->blocks;
    }

    /**
     * Get the tabs by their name in the address
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return $this->tabs;
    }

    /**
     * Get the blocks that always show and those of the tabs
     *
     * @return list<Block>
     */
    public function allBlocks(): array
    {
        return array_merge($this->blocks, ...array_values(array_map(static fn(Tab $tab): array => $tab->blocks, $this->tabs)));
    }

    /**
     * Get every value that a block shows
     *
     * @return list<Entry|string>
     */
    public function getEntries(): array
    {
        return array_merge(...array_map(static fn(Block $block): array => $block->getEntries(), $this->allBlocks()));
    }

    /**
     * Determine if nothing is described, so that the form and the grid decide
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->blocks === [] && $this->tabs === [];
    }
}
