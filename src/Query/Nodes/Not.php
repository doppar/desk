<?php

namespace Doppar\Desk\Query\Nodes;

final readonly class Not implements Node
{
    /**
     * @param Node $child
     */
    public function __construct(public Node $child) {}

    /**
     * Describe the node for the filter builder
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['type' => 'not', 'child' => $this->child->toArray()];
    }
}
