<?php

namespace Doppar\Desk\Query\Nodes;

final readonly class AnyOf implements Node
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
        return ['type' => 'any', 'children' => array_map(static fn(Node $node): array => $node->toArray(), $this->children)];
    }
}
