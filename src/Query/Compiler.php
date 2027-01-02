<?php

namespace Doppar\Desk\Query;

use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\AnyOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;
use Doppar\Desk\Query\Nodes\Not;
use Doppar\Desk\Query\Nodes\Phrase;
use Doppar\Desk\Search\TextSearch;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

final readonly class Compiler
{
    /**
     * @param array<string, Filter> $filters
     * @param list<string> $searchable
     * @param TextSearch|null $engine
     */
    public function __construct(
        private array $filters,
        private array $searchable,
        private ?TextSearch $engine = null,
    ) {}

    /**
     * Find what is wrong with a filter before it is applied
     *
     * @param ParsedFilter $filter
     * @return ParsedFilter
     */
    public function check(ParsedFilter $filter): ParsedFilter
    {
        $problems = [...$filter->problems, ...$this->problemsOf($filter->node)];

        $engine = $problems === [] && $this->searchable === [] ? $this->engine : null;

        if ($engine !== null) {
            foreach ($this->texts($filter->node) as ['text' => $text, 'negated' => $negated]) {
                if (!$engine->answers($text, $negated)) {
                    $problems[] = $engine->isCut($text) ? self::tooMany() : Words::of('Searching does not work right now. Try it again later.');
                }
            }
        }

        return new ParsedFilter($filter->node, array_values(array_unique($problems)));
    }

    /**
     * Add a filter to a query
     *
     * @param Builder $query
     * @param ParsedFilter $filter
     * @return Builder
     */
    public function apply(Builder $query, ParsedFilter $filter): Builder
    {
        if (!$filter->isValid()) {
            throw new \LogicException('A filter with problems cannot be applied.');
        }

        if ($filter->node !== null) {
            $query->whereNested(fn(Builder $nested) => $this->compile($nested, $filter->node, false));
        }

        return $query;
    }

    /**
     * Get the loose words of a filter, with those together that are searched together
     *
     * @param Node|null $node
     * @param bool $negated
     * @return list<array{text: string, negated: bool}>
     */
    private function texts(?Node $node, bool $negated = false): array
    {
        if ($node instanceof Not) {
            return $this->texts($node->child, !$negated);
        }

        if (!$node instanceof AllOf && !$node instanceof AnyOf) {
            return $node instanceof Phrase ? [['text' => $node->text, 'negated' => $negated]] : [];
        }

        $loose = $node instanceof AllOf ? self::loose($node) : '';
        $others = $node instanceof AllOf ? array_filter($node->children, static fn(Node $child): bool => !$child instanceof Phrase) : $node->children;

        return [
            ...($loose === '' ? [] : [['text' => $loose, 'negated' => $negated]]),
            ...array_merge(...array_map(fn(Node $child): array => $this->texts($child, $negated), array_values($others))),
        ];
    }

    /**
     * Get what people should know about the rows that the search engine found
     *
     * @param ParsedFilter $filter
     * @return string|null
     */
    public function note(ParsedFilter $filter): ?string
    {
        $isCut = $this->engine !== null && $filter->isValid()
            && array_any($this->texts($filter->node), fn(array $text): bool => !$text['negated'] && $this->engine->isCut($text['text']));

        return $isCut ? self::tooMany() : null;
    }

    /**
     * Say that the search engine found more rows than it hands over
     *
     * @return string
     */
    private static function tooMany(): string
    {
        return Words::of('The search found too many rows and only looks at the best :count. Add another word.', ['count' => Words::number(TextSearch::ROWS)]);
    }

    /**
     * Get the loose words that every row has to fit
     *
     * @param Node|null $node
     * @return string
     */
    public static function loose(?Node $node): string
    {
        $words = array_map(
            static fn(?Node $child): string => $child instanceof Phrase ? $child->text : '',
            $node instanceof AllOf ? $node->children : [$node]
        );

        return implode(' ', array_filter($words, static fn(string $word): bool => $word !== ''));
    }

    /**
     * Add one node to a query, turned around when it is negated
     *
     * @param Builder $query
     * @param Node $node
     * @param bool $negated
     * @return void
     */
    private function compile(Builder $query, Node $node, bool $negated): void
    {
        if ($this->searchTogether($query, $node, $negated)) {
            return;
        }

        match (true) {
            $node instanceof Not => $this->compile($query, $node->child, !$negated),
            $node instanceof Condition => $this->filters[$node->field]->apply($query, $node, $negated),
            $node instanceof Phrase => $this->search($query, $node->text, $negated),
            $node instanceof AllOf => $this->join($query, $node->children, $negated ? 'OR' : 'AND', $negated),
            $node instanceof AnyOf => $this->join($query, $node->children, $negated ? 'AND' : 'OR', $negated),
            default => throw new \LogicException('Unknown filter node ' . $node::class . '.'),
        };
    }

    /**
     * Let the search engine look for the loose words of a node at once, when there is one that answers
     *
     * @param Builder $query
     * @param Node $node
     * @param bool $negated
     * @return bool
     */
    private function searchTogether(Builder $query, Node $node, bool $negated): bool
    {
        if ($this->engine === null || (!$node instanceof Phrase && !$node instanceof AllOf)) {
            return false;
        }

        $engine = $this->engine;
        $text = self::loose($node);

        if ($text === '' || !$engine->answers($text, $negated)) {
            return false;
        }

        $others = $node instanceof AllOf ? array_values(array_filter($node->children, static fn(Node $child): bool => !$child instanceof Phrase)) : [];
        $query->whereNested(fn(Builder $nested): bool => $engine->match($nested, $text, $negated));
        $this->join($query, $others, $negated ? 'OR' : 'AND', $negated);

        return true;
    }

    /**
     * Add several nodes to a query
     *
     * @param Builder $query
     * @param list<Node> $nodes
     * @param string $boolean
     * @param bool $negated
     * @return void
     */
    private function join(Builder $query, array $nodes, string $boolean, bool $negated): void
    {
        foreach ($nodes as $node) {
            $query->whereNested(fn(Builder $nested) => $this->compile($nested, $node, $negated), $boolean);
        }
    }

    /**
     * Look for text in every searchable column
     *
     * @param Builder $query
     * @param string $text
     * @param bool $negated
     * @return void
     */
    private function search(Builder $query, string $text, bool $negated): void
    {
        $pattern = '%' . Like::escape($query, $text) . '%';

        foreach ($this->searchable as $path) {
            $dot = strrpos($path, '.');
            $column = $dot === false ? $path : substr($path, $dot + 1);
            $relation = $dot === false ? null : substr($path, 0, $dot);
            $match = static fn(Builder $related) => $related->whereLike($column, $pattern);

            match (true) {
                $relation !== null => $query->whereNested(
                    static fn(Builder $nested) => Related::apply($nested, $relation, $match, !$negated),
                    $negated ? 'AND' : 'OR'
                ),
                $negated => $query->whereNested(
                    static fn(Builder $nested) => $nested->where($column, Like::negation($nested), $pattern)->orWhereNull($column)
                ),
                default => $query->orWhereLike($column, $pattern),
            };
        }
    }

    /**
     * Find what is wrong with a node and the ones inside it
     *
     * @param Node|null $node
     * @return list<string>
     */
    private function problemsOf(?Node $node): array
    {
        return match (true) {
            $node instanceof Not => $this->problemsOf($node->child),
            $node instanceof AllOf, $node instanceof AnyOf => array_merge(...array_map($this->problemsOf(...), $node->children)),
            $node instanceof Condition => array_filter([$this->problemOf($node)]),
            $node instanceof Phrase && $this->searchable === [] && $this->engine === null => [Words::of('This list cannot be searched. Use a filter.')],
            default => [],
        };
    }

    /**
     * Find what is wrong with a condition
     *
     * @param Condition $condition
     * @return string|null
     */
    private function problemOf(Condition $condition): ?string
    {
        if (isset($this->filters[$condition->field])) {
            return $condition->operator->isComparison() && $condition->operator !== Operator::Between && count($condition->values) > 1
                ? Words::of('":filter" can be compared with one value only.', ['filter' => $condition->field])
                : $this->filters[$condition->field]->problem($condition);
        }

        $closest = $this->closest($condition->field);

        return $closest === null
            ? Words::of('There is no filter ":filter". Put the text in quotes to search for it.', ['filter' => $condition->field])
            : Words::of('There is no filter ":filter". Did you mean ":other"?', ['filter' => $condition->field, 'other' => $closest]);
    }

    /**
     * Find the filter that was probably meant
     *
     * @param string $field
     * @return string|null
     */
    private function closest(string $field): ?string
    {
        $distances = [];

        foreach (array_keys($this->filters) as $name) {
            $distances[$name] = str_starts_with($name, $field) ? 0 : levenshtein($field, $name);
        }

        asort($distances);
        $name = array_key_first($distances);

        return $name !== null && $distances[$name] <= max(1, intdiv(strlen($field), 3)) ? $name : null;
    }
}
