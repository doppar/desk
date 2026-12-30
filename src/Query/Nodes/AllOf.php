<?php

namespace Doppar\Desk\Query\Nodes;

final readonly class AllOf implements Node
{
    /**
     * @param list<Node> $children
     */
    public function __construct(public array $children) {}

    /**
     * Describe the node for the filter builder
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['type' => 'all', 'children' => array_map(static fn(Node $node): array => $node->toArray(), $this->children)];
    }
}
