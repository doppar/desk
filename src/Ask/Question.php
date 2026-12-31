<?php

namespace Doppar\Desk\Ask;

use Doppar\Desk\Account\InvalidInput;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Query\Nodes\AllOf;
use Doppar\Desk\Query\Nodes\AnyOf;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Nodes\Node;
use Doppar\Desk\Query\Nodes\Not;
use Doppar\Desk\Query\Value;
use Doppar\Desk\Query\Writer;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Words;

final readonly class Question
{
    public const FIELD = 'question';

    private const MAX_LENGTH = 500;

    private const ATTEMPTS = 2;

    private Grid $grid;

    /**
     * @param Assistant $assistant
     * @param Resource $resource
     */
    public function __construct(
        private Assistant $assistant,
        private Resource $resource,
    ) {
        $this->grid = $resource->getGrid();
    }

    /**
     * Turn a question into a filter that this list understands
     *
     * @param string $text
     * @return Answer
     */
    public function answer(string $text): Answer
    {
        $text = mb_check_encoding($text, 'UTF-8') ? trim($text) : '';

        if ($text === '' || mb_strlen($text) > self::MAX_LENGTH) {
            throw $this->problem(Words::of('Ask in one or two short sentences.'));
        }

        $instructions = (new Briefing($this->resource))->text();
        $question = $text;

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            $reply = $this->assistant->ask($instructions, $question);
            $answer = Answer::parse($reply);
            $problems = $answer === null ? ['The answer has to be JSON and nothing else.'] : $this->problemsOf($answer);

            if ($answer !== null && $problems === []) {
                return $this->finish($answer);
            }

            $question = "{$text}\n\nYou answered this before:\n{$reply}\n\nIt cannot be used:\n" . implode("\n", $problems) . "\n\nAnswer the question again.";
        }

        throw $this->problem(Words::of('The question was not understood. Try other words.'));
    }

    /**
     * Find what is wrong with an answer
     *
     * @param Answer $answer
     * @return list<string>
     */
    private function problemsOf(Answer $answer): array
    {
        $problems = $this->query($answer->filter)->filter()->problems;
        $column = $this->grid->getColumns()[ltrim($answer->sort, '-')] ?? null;

        if ($answer->sort !== '' && !$column?->isSortable()) {
            $problems[] = "There is no column \"{$answer->sort}\" to sort by.";
        }

        return $problems;
    }

    /**
     * Put the real names of related rows in an answer
     *
     * @param Answer $answer
     * @return Answer
     */
    private function finish(Answer $answer): Answer
    {
        if ($answer->isEmpty()) {
            throw $this->problem(Words::of('This list has no filter for that. Try other words.'));
        }

        $node = $this->query($answer->filter)->filter()->node;
        $filter = $node === null ? '' : Writer::write($this->complete($node));

        if (!$this->query($filter)->filter()->isValid()) {
            throw $this->problem(Words::of('This fits too many rows. Ask for something more precise.'));
        }

        return new Answer($filter, $answer->sort, $answer->missing);
    }

    /**
     * Replace the names that were asked for with those that exist
     *
     * @param Node $node
     * @return Node
     */
    private function complete(Node $node): Node
    {
        return match (true) {
            $node instanceof AllOf => new AllOf(array_map($this->complete(...), $node->children)),
            $node instanceof AnyOf => new AnyOf(array_map($this->complete(...), $node->children)),
            $node instanceof Not => new Not($this->complete($node->child)),
            $node instanceof Condition => $this->named($node),
            default => $node,
        };
    }

    /**
     * Replace the names in one condition
     *
     * @param Condition $condition
     * @return Condition
     */
    private function named(Condition $condition): Condition
    {
        $filter = $this->grid->getFilters()[$condition->field];

        if ($condition->operator->isComparison() || $condition->isKeyword('any') || $condition->isKeyword('none')) {
            return $condition;
        }

        $values = [];

        foreach ($condition->values() as $value) {
            $names = $filter->names($this->resource->records(), $value->text);

            if ($names === null) {
                return $condition;
            }

            if ($names === []) {
                throw $this->problem(Words::of('Nothing called ":text" was found in :field.', ['text' => $value->text, 'field' => $filter->getLabel()]));
            }

            foreach ($names as $name) {
                $values[$name] = new Value((string) $name, true);
            }
        }

        return new Condition($condition->field, $condition->operator, array_values($values));
    }

    /**
     * Read a filter for this list
     *
     * @param string $filter
     * @return GridQuery
     */
    private function query(string $filter): GridQuery
    {
        return new GridQuery($this->resource, $this->grid, $filter);
    }

    /**
     * Describe why there is no answer
     *
     * @param string $message
     * @return InvalidInput
     */
    private function problem(string $message): InvalidInput
    {
        return new InvalidInput([self::FIELD => $message]);
    }
}
