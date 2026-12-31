<?php

namespace Doppar\Desk\Overview;

use Doppar\Desk\Support\Words;

final readonly class Tab
{
    /**
     * @param string $label
     * @param list<Block> $blocks
     * @param string|null $icon
     */
    public function __construct(
        private string $label,
        public array $blocks,
        public ?string $icon = null,
    ) {}

    /**
     * Get the label
     *
     * @return string
     */
    public function getLabel(): string
    {
        return Words::of($this->label);
    }
}
