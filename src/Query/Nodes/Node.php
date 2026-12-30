<?php

namespace Doppar\Desk\Query\Nodes;

interface Node
{
    /**
     * Describe the node for the filter builder
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
