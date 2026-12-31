<?php

namespace Doppar\Desk\Query;

use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\AnyOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;
use Doppar\Desk\Query\Nodes\Not;
use Doppar\Desk\Query\Nodes\Phrase;
use Doppar\Desk\Support\Words;

final class Parser
{
    private const MAX_LENGTH = 2000;

    private const MAX_TERMS = 60;

    private const MAX_DEPTH = 8;

    private string $text = '';

    private int $position = 0;

    private int $terms = 0;

    /**
     * @var list<string>
     */
    private array $problems = [];

    /**
     * Read a filter as it was typed
     *
     * @param string $text
     * @return ParsedFilter
     */
    public function parse(string $text): ParsedFilter
    {
        $this->text = $text;
        $this->position = 0;
        $this->terms = 0;
        $this->problems = [];

        if (!mb_check_encoding($text, 'UTF-8')) {
            return new ParsedFilter(null, [Words::of('The filter contains characters that cannot be read.')]);
        }

        if (strlen($text) > self::MAX_LENGTH) {
            return new ParsedFilter(null, [Words::of('The filter is too long.')]);
        }

        $node = $this->anyOf(0);

        if ($this->terms > self::MAX_TERMS) {
            $this->problems[] = Words::of('The filter has too many conditions.');
        }

        return new ParsedFilter($node, array_values(array_unique($this->problems)));
    }

    /**
     * Read groups separated by OR
     *
     * @param int $depth
     * @return Node|null
     */
    private function anyOf(int $depth): ?Node
    {
        $groups = [];

        do {
            $group = $this->allOf($depth);

            if ($group !== null) {
                $groups[] = $group;
            }
        } while ($this->takeKeyword('OR'));

        return count($groups) > 1 ? new AnyOf($groups) : ($groups[0] ?? null);
    }

    /**
     * Read the terms of one group
     *
     * @param int $depth
     * @return Node|null
     */
    private function allOf(int $depth): ?Node
    {
        $nodes = [];

        while (true) {
            $this->skipSpaces();

            if ($this->ended() || $this->keywordAhead('OR') || ($depth > 0 && $this->peek() === ')')) {
                break;
            }

            if ($this->takeKeyword('AND')) {
                continue;
            }

            $node = $this->term($depth);

            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        return count($nodes) > 1 ? new AllOf($nodes) : ($nodes[0] ?? null);
    }

    /**
     * Read a group in brackets, a condition or a search word
     *
     * @param int $depth
     * @return Node|null
     */
    private function term(int $depth): ?Node
    {
        if ($this->peek() === ')') {
            $this->position++;
            $this->problems[] = Words::of('There is a closing bracket without an opening one.');

            return null;
        }

        if ($this->peek() === '-' && preg_match('/\G-[\p{L}\p{N}"(]/u', $this->text, $match, 0, $this->position) === 1) {
            $this->position++;
            $child = $this->term($depth);

            return $child === null ? null : new Not($child);
        }

        if ($this->peek() === '(') {
            return $this->group($depth);
        }

        $this->terms++;

        if (preg_match('/\G([A-Za-z][\w.-]*):/', $this->text, $match, 0, $this->position) === 1) {
            $this->position += strlen($match[0]);

            return $this->condition(strtolower($match[1]));
        }

        $word = $this->value('');

        return $word === null || $word->text === '' ? null : new Phrase($word->text);
    }

    /**
     * Read a group in brackets, which closes at the end when its bracket is not typed yet
     *
     * @param int $depth
     * @return Node|null
     */
    private function group(int $depth): ?Node
    {
        $this->position++;

        if ($depth >= self::MAX_DEPTH) {
            $this->problems[] = Words::of('The filter has too many groups inside each other.');
            $this->position = strlen($this->text);

            return null;
        }

        $node = $this->anyOf($depth + 1);

        if ($this->peek() === ')') {
            $this->position++;
        }

        return $node;
    }

    /**
     * Read the operator and the values of a condition, or nothing while it is still being typed
     *
     * @param string $field
     * @return Condition|null
     */
    private function condition(string $field): ?Condition
    {
        $operator = Operator::Is;

        if (preg_match('/\G(>=|<=|>|<|=)/', $this->text, $match, 0, $this->position) === 1) {
            $operator = Operator::from($match[1]);
            $this->position += strlen($match[1]);
        }

        $values = [];

        do {
            $value = $this->value(',');

            if ($value !== null && ($value->text !== '' || $value->quoted)) {
                $values[] = $value;
            }
        } while ($this->take(','));

        if ($values === []) {
            return null;
        }

        if ($operator === Operator::Is && count($values) === 1 && !$values[0]->quoted && str_contains($values[0]->text, '..')) {
            [$from, $to] = array_map(trim(...), explode('..', $values[0]->text, 2));

            if ($from === '' && $to === '') {
                return null;
            }

            return new Condition($field, Operator::Between, [
                $from === '' ? null : new Value($from),
                $to === '' ? null : new Value($to),
            ]);
        }

        return new Condition($field, $operator, $values);
    }

    /**
     * Read one value, in quotes or up to the next space
     *
     * @param string $stops
     * @return Value|null
     */
    private function value(string $stops): ?Value
    {
        if ($this->peek() === '"') {
            preg_match('/\G"((?:[^"\\\\]|\\\\.)*)("|$|\\\\$)/su', $this->text, $match, 0, $this->position);
            $this->position += strlen($match[0] ?? '"');

            return new Value(trim((string) preg_replace('/\\\\(["\\\\])/', '$1', $match[1] ?? '')), true);
        }

        $pattern = '/\G[^\s()"' . preg_quote($stops, '/') . ']+/u';

        if (preg_match($pattern, $this->text, $match, 0, $this->position) !== 1) {
            return null;
        }

        $this->position += strlen($match[0]);

        return new Value($match[0]);
    }

    /**
     * Move past a character when it is the next one
     *
     * @param string $character
     * @return bool
     */
    private function take(string $character): bool
    {
        if ($this->peek() !== $character) {
            return false;
        }

        $this->position++;

        return true;
    }

    /**
     * Move past a word such as OR when it is the next one
     *
     * @param string $keyword
     * @return bool
     */
    private function takeKeyword(string $keyword): bool
    {
        $this->skipSpaces();

        if (!$this->keywordAhead($keyword)) {
            return false;
        }

        $this->position += strlen($keyword);

        return true;
    }

    /**
     * Determine if a word such as OR is the next one
     *
     * @param string $keyword
     * @return bool
     */
    private function keywordAhead(string $keyword): bool
    {
        return preg_match('/\G' . $keyword . '(?=[\s()]|$)/', $this->text, $match, 0, $this->position) === 1;
    }

    /**
     * Move past the spaces
     *
     * @return void
     */
    private function skipSpaces(): void
    {
        preg_match('/\G\s*/u', $this->text, $match, 0, $this->position);
        $this->position += strlen($match[0] ?? '');
    }

    /**
     * Get the next character
     *
     * @return string
     */
    private function peek(): string
    {
        return $this->text[$this->position] ?? '';
    }

    /**
     * Determine if everything has been read
     *
     * @return bool
     */
    private function ended(): bool
    {
        return $this->position >= strlen($this->text);
    }
}
