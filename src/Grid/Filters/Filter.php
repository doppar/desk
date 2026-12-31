<?php

namespace Doppar\Desk\Grid\Filters;

use Closure;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Query\Operator;
use Doppar\Desk\Query\Related;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;

abstract class Filter
{
    use HasLabel;

    protected string $column;

    protected ?string $relation = null;

    protected ?Closure $using = null;

    protected bool $pinned = false;

    /**
     * @param string $name
     */
    final public function __construct(protected string $name)
    {
        $this->column($name);
        $this->name = strtolower(str_replace('.', '-', $name));
        $this->label ??= Text::headline($name);
    }

    /**
     * Create a filter, named as it is typed
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * Set the name that is typed, which has to start with a letter from A to Z
     *
     * @param string $name
     * @return static
     */
    public function named(string $name): static
    {
        if (preg_match('/^[a-z][a-z0-9_.-]*$/i', $name) === 1) {
            $this->name = strtolower($name);
        }

        return $this;
    }

    /**
     * Set the column to filter, such as "status" or "user.name"
     *
     * @param string $column
     * @return static
     */
    public function column(string $column): static
    {
        $dot = strrpos($column, '.');

        $this->relation = $dot === false ? null : substr($column, 0, $dot);
        $this->column = $dot === false ? $column : substr($column, $dot + 1);

        return $this;
    }

    /**
     * Replace how the filter changes the query
     *
     * @param Closure(Builder, Condition, bool): mixed $using
     * @return static
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * Always show the filter above the grid
     *
     * @param bool $pinned
     * @return static
     */
    public function pinned(bool $pinned = true): static
    {
        $this->pinned = $pinned;

        return $this;
    }

    /**
     * Determine if the filter is always shown above the grid
     *
     * @return bool
     */
    public function isPinned(): bool
    {
        return $this->pinned;
    }

    /**
     * Get the kind of filter for the browser
     *
     * @return string
     */
    abstract public function type(): string;

    /**
     * Keep the rows whose column meets the condition
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    abstract protected function match(Builder $query, string $column, Condition $condition): void;

    /**
     * Keep the rows whose column has a value that does not meet the condition
     *
     * @param Builder $query
     * @param string $column
     * @param Condition $condition
     * @return void
     */
    abstract protected function mismatch(Builder $query, string $column, Condition $condition): void;

    /**
     * Get what is wrong with a condition
     *
     * @param Condition $condition
     * @return string|null
     */
    public function problem(Condition $condition): ?string
    {
        return $condition->operator->isComparison()
            ? Words::of('":filter" cannot be compared with :sign.', ['filter' => $this->name, 'sign' => $condition->operator->value])
            : null;
    }

    /**
     * Add the condition to a query
     *
     * @param Builder $query
     * @param Condition $condition
     * @param bool $negated
     * @return void
     */
    public function apply(Builder $query, Condition $condition, bool $negated = false): void
    {
        if ($this->using !== null) {
            ($this->using)($query, $condition, $negated);

            return;
        }

        if ($this->isPresence($condition)) {
            $this->applyPresence($query, $condition->isKeyword('any') !== $negated);

            return;
        }

        if ($this->relation !== null) {
            $match = fn(Builder $related) => $this->match($related, $this->column, $condition);
            Related::apply($query, $this->relation, $match, !$negated);

            return;
        }

        if (!$negated) {
            $this->match($query, $this->column, $condition);

            return;
        }

        $query->whereNested(fn(Builder $nested) => $this->mismatch($nested, $this->column, $condition));
        $query->orWhereNull($this->column);
    }

    /**
     * Determine if the condition asks whether there is a value at all
     *
     * @param Condition $condition
     * @return bool
     */
    protected function isPresence(Condition $condition): bool
    {
        return $condition->isKeyword('any') || $condition->isKeyword('none');
    }

    /**
     * Keep the rows with a value, or the rows without one
     *
     * @param Builder $query
     * @param bool $present
     * @return void
     */
    protected function applyPresence(Builder $query, bool $present): void
    {
        if ($this->relation !== null) {
            Related::apply($query, $this->relation, null, $present);

            return;
        }

        $present ? $query->whereNotNull($this->column) : $query->whereNull($this->column);
    }

    /**
     * Get the options to pick from, with the number of rows of each
     *
     * @param Builder $rows
     * @param string $search
     * @param bool $counted
     * @return list<array{value: string, label: string, count: int|null, color: string|null, icon: string|null}>
     */
    public function choices(Builder $rows, string $search = '', bool $counted = true): array
    {
        return [];
    }

    /**
     * Get the names of related rows that fit a name somebody asked for, or null when there is nothing to look up
     *
     * @param Builder $rows
     * @param string $name
     * @return list<string>|null
     */
    public function names(Builder $rows, string $name): ?array
    {
        return null;
    }

    /**
     * Describe the filter for the browser
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->getLabel(),
            'type' => $this->type(),
            'pinned' => $this->pinned,
        ];
    }

    /**
     * Determine if the operator is one that the filter understands besides a plain value
     *
     * @param Condition $condition
     * @param Operator ...$operators
     * @return bool
     */
    protected function uses(Condition $condition, Operator ...$operators): bool
    {
        return in_array($condition->operator, $operators, true);
    }
}
