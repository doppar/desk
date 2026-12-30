<?php

namespace Doppar\Desk\Query;

use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;

final readonly class ParsedFilter
{
    /**
     * @param Node|null $node
     * @param list<string> $problems
     */
    public function __construct(
        public ?Node $node,
        public array $problems = [],
    ) {}

    /**
     * Determine if the filter can be applied
     *
     * @return bool
     */
    public function isValid(): bool
    {
        return $this->problems === [];
    }

    /**
     * Get the same filter without the conditions every row has to meet on one field
     *
     * @param string $field
     * @return self
     */
    public function without(string $field): self
    {
        $isField = static fn(Node $node): bool => $node instanceof Condition && $node->field === $field;

        if ($this->node instanceof AllOf) {
            $children = array_values(array_filter($this->node->children, static fn(Node $node): bool => !$isField($node)));

            return new self($children === [] ? null : new AllOf($children), $this->problems);
        }

        return $this->node !== null && $isField($this->node) ? new self(null, $this->problems) : $this;
    }
}
