<?php

namespace Doppar\Desk\Query;

use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\AnyOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;
use Doppar\Desk\Query\Nodes\Not;
use Doppar\Desk\Query\Nodes\Phrase;
use Doppar\Desk\Support\Like;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

final readonly class Compiler
{
    /**
     * @param array<string, Filter> $filters
     * @param list<string> $searchable
     */
    public function __construct(
        private array $filters,
        private array $searchable,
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
     * Add one node to a query, turned around when it is negated
     *
     * @param Builder $query
     * @param Node $node
     * @param bool $negated
     * @return void
     */
    private function compile(Builder $query, Node $node, bool $negated): void
    {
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
            $node instanceof Phrase && $this->searchable === [] => [Words::of('This list cannot be searched. Use a filter.')],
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
