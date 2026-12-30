<?php

namespace Doppar\Desk\Query\Nodes;

use Doppar\Desk\Query\Operator;
use Doppar\Desk\Query\Value;

final readonly class Condition implements Node
{
    /**
     * @param string $field
     * @param Operator $operator
     * @param list<Value|null> $values
     */
    public function __construct(
        public string $field,
        public Operator $operator,
        public array $values,
    ) {}

    /**
     * Get the values that were written, without the open ends of a range
     *
     * @return list<Value>
     */
    public function values(): array
    {
        return array_values(array_filter($this->values));
    }

    /**
     * Get the first value as text
     *
     * @return string
     */
    public function text(): string
    {
        return $this->values()[0]->text ?? '';
    }

    /**
     * Determine if the only value is the given keyword
     *
     * @param string $keyword
     * @return bool
     */
    public function isKeyword(string $keyword): bool
    {
        return $this->operator === Operator::Is
            && count($this->values) === 1
            && $this->values()[0]->isKeyword($keyword);
    }

    /**
     * Describe the node for the filter builder
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => 'condition',
            'field' => $this->field,
            'operator' => $this->operator->value,
            'values' => array_map(static fn(?Value $value): ?string => $value?->text, $this->values),
        ];
    }
}
