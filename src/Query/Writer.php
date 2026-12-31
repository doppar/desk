<?php

namespace Doppar\Desk\Query;

use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\AnyOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;
use Doppar\Desk\Query\Nodes\Not;
use Doppar\Desk\Query\Nodes\Phrase;

final class Writer
{
    /**
     * Write a filter as text that reads back as the same filter
     *
     * @param Node|null $node
     * @return string
     */
    public static function write(?Node $node): string
    {
        return match (true) {
            $node === null => '',
            $node instanceof Not => self::negate($node->child),
            $node instanceof AllOf => implode(' ', array_map(static fn(Node $child): string => $child instanceof AnyOf ? '(' . self::write($child) . ')' : self::write($child), $node->children)),
            $node instanceof AnyOf => implode(' OR ', array_map(static fn(Node $child): string => $child instanceof AnyOf ? '(' . self::write($child) . ')' : self::write($child), $node->children)),
            $node instanceof Condition => self::condition($node),
            $node instanceof Phrase => self::word($node->text),
            default => throw new \LogicException('Unknown filter node ' . $node::class . '.'),
        };
    }

    /**
     * Write the opposite of a node
     *
     * @param Node $node
     * @return string
     */
    private static function negate(Node $node): string
    {
        return match (true) {
            $node instanceof Not => self::write($node->child),
            $node instanceof AllOf, $node instanceof AnyOf => '-(' . self::write($node) . ')',
            default => '-' . self::write($node),
        };
    }

    /**
     * Write a condition
     *
     * @param Condition $condition
     * @return string
     */
    private static function condition(Condition $condition): string
    {
        $values = array_map(self::value(...), $condition->values);

        return "{$condition->field}:" . ($condition->operator === Operator::Between
            ? implode('..', $values)
            : $condition->operator->value . implode(',', $values));
    }

    /**
     * Write a value, in quotes when it had them or cannot do without
     *
     * @param Value|null $value
     * @return string
     */
    private static function value(?Value $value): string
    {
        return match (true) {
            $value === null => '',
            $value->quoted => self::quote($value->text),
            default => $value->text,
        };
    }

    /**
     * Write a word to search for
     *
     * @param string $text
     * @return string
     */
    private static function word(string $text): string
    {
        return preg_match('/^[\p{L}\p{N}_]+$/u', $text) === 1 && !in_array($text, ['OR', 'AND'], true) ? $text : self::quote($text);
    }

    /**
     * Put text in quotes
     *
     * @param string $text
     * @return string
     */
    private static function quote(string $text): string
    {
        return '"' . addcslashes($text, '"\\') . '"';
    }
}
