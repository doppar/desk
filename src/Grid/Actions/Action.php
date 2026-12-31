<?php

namespace Doppar\Desk\Grid\Actions;

use Closure;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class Action
{
    use HasLabel;

    protected ?string $icon = null;

    protected bool $danger = false;

    protected string|Closure|null $confirm = null;

    protected string $ability = 'update';

    protected ?Closure $visible = null;

    protected ?Closure $using = null;

    protected ?string $success = null;

    protected bool $onRows = true;

    protected bool $onSelection = true;

    /**
     * @param string $name
     */
    final public function __construct(protected string $name)
    {
        $this->setUp();
    }

    /**
     * Create an action
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * Prepare an action class that has its own defaults
     *
     * @return void
     */
    protected function setUp(): void {}

    /**
     * Set what the action does with a row
     *
     * @param Closure(Model): mixed $using
     * @return static
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * Set the icon
     *
     * @param string $icon
     * @return static
     */
    public function icon(string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Mark the action as one that destroys something
     *
     * @param bool $danger
     * @return static
     */
    public function danger(bool $danger = true): static
    {
        $this->danger = $danger;

        return $this;
    }

    /**
     * Ask a question before the action runs
     *
     * @param string|Closure(int): string $question
     * @return static
     */
    public function confirm(string|Closure $question): static
    {
        $this->confirm = $question;

        return $this;
    }

    /**
     * Set the ability of the resource that is needed
     *
     * @param string $ability
     * @return static
     */
    public function ability(string $ability): static
    {
        $this->ability = $ability;

        return $this;
    }

    /**
     * Offer the action only for some rows
     *
     * @param Closure(Model): bool $visible
     * @return static
     */
    public function visible(Closure $visible): static
    {
        $this->visible = $visible;

        return $this;
    }

    /**
     * Set the message to show afterwards
     *
     * @param string $message
     * @return static
     */
    public function success(string $message): static
    {
        $this->success = $message;

        return $this;
    }

    /**
     * Offer the action for one row at a time
     *
     * @return static
     */
    public function onlyOnRows(): static
    {
        $this->onSelection = false;

        return $this;
    }

    /**
     * Offer the action for selected rows only
     *
     * @return static
     */
    public function onlyOnSelection(): static
    {
        $this->onRows = false;

        return $this;
    }

    /**
     * Get the icon
     *
     * @return string|null
     */
    public function getIcon(): ?string
    {
        return $this->icon;
    }

    /**
     * Get the ability of the resource that is needed
     *
     * @return string
     */
    public function getAbility(): string
    {
        return $this->ability;
    }

    /**
     * Get the question to ask first
     *
     * @param int $count
     * @return string|null
     */
    public function question(int $count = 1): ?string
    {
        return $this->confirm instanceof Closure ? ($this->confirm)($count) : ($this->confirm === null ? null : Words::of($this->confirm));
    }

    /**
     * Get the message to show afterwards
     *
     * @param int $count
     * @return string
     */
    public function message(int $count): string
    {
        return $this->success !== null
            ? Words::of($this->success)
            : Words::count($count, ':action: :count row done.', ':action: :count rows done.', ['action' => $this->getLabel()]);
    }

    /**
     * Determine if the action destroys something
     *
     * @return bool
     */
    public function isDanger(): bool
    {
        return $this->danger;
    }

    /**
     * Determine if the action is offered for one row at a time
     *
     * @return bool
     */
    public function isOnRows(): bool
    {
        return $this->onRows;
    }

    /**
     * Determine if the action is offered for selected rows
     *
     * @return bool
     */
    public function isOnSelection(): bool
    {
        return $this->onSelection;
    }

    /**
     * Determine if the action is offered for a row
     *
     * @param Model $record
     * @return bool
     */
    public function isVisibleFor(Model $record): bool
    {
        return $this->visible === null || ($this->visible)($record) === true;
    }

    /**
     * Run the action on a row
     *
     * @param Model $record
     * @return void
     */
    public function run(Model $record): void
    {
        if ($this->using === null) {
            throw new \LogicException("The action \"{$this->name}\" does nothing yet. Give it a callback with using().");
        }

        ($this->using)($record);
    }
}
