<?php

namespace Doppar\Desk\Query\Nodes;

final readonly class Phrase implements Node
{
    /**
     * @param string $text
     */
    public function __construct(public string $text) {}

    /**
     * Describe the node for the filter builder
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['type' => 'phrase', 'text' => $this->text];
    }
}
