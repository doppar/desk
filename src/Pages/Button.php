<?php

namespace Doppar\Desk\Pages;

use Closure;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Form;
use Doppar\Desk\Grid\Concerns\HasLabel;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

class Button
{
    use HasLabel;

    protected string $name;

    protected ?string $icon = null;

    protected bool $main = false;

    protected bool $danger = false;

    protected ?string $confirm = null;

    protected ?string $ability = null;

    protected ?string $success = null;

    protected ?string $url = null;

    protected ?Closure $visible = null;

    protected ?Closure $using = null;

    /**
     * @var list<Field>
     */
    protected array $fields = [];

    /**
     * @param string $name
     */
    final public function __construct(string $name)
    {
        $this->name = Text::slug($name);
        $this->label = Text::headline($name);

        if ($this->name === '') {
            throw new \LogicException('A button needs a name with letters or numbers.');
        }
    }

    /**
     * Create a button
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * Set what the button runs. A text it returns becomes the message.
     *
     * @param Closure(array<string, mixed>): mixed $using
     * @return static
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * Open an address instead of running something
     *
     * @param string $url
     * @return static
     */
    public function url(string $url): static
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Ask for values first
     *
     * @param list<Field> $fields
     * @return static
     */
    public function fields(array $fields): static
    {
        $this->fields = $fields;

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
     * Make this the button that stands out
     *
     * @param bool $main
     * @return static
     */
    public function main(bool $main = true): static
    {
        $this->main = $main;

        return $this;
    }

    /**
     * Mark a button that destroys something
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
     * Ask a question first
     *
     * @param string $question
     * @return static
     */
    public function confirm(string $question): static
    {
        $this->confirm = $question;

        return $this;
    }

    /**
     * Set the ability that is needed, instead of one with the name of the button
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
     * Show the button only sometimes
     *
     * @param Closure(object|null): bool $visible
     * @return static
     */
    public function visible(Closure $visible): static
    {
        $this->visible = $visible;

        return $this;
    }

    /**
     * Set the message after it ran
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
     * Get the address to open
     *
     * @return string|null
     */
    public function getUrl(): ?string
    {
        return $this->url;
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
     * Get the ability that is needed
     *
     * @return string
     */
    public function getAbility(): string
    {
        return $this->ability ?? $this->name;
    }

    /**
     * Get the question to ask first
     *
     * @return string|null
     */
    public function getQuestion(): ?string
    {
        return $this->confirm === null ? null : Words::of($this->confirm);
    }

    /**
     * Get the form with the values to ask for
     *
     * @return Form
     */
    public function getForm(): Form
    {
        return $this->fields === [] ? new Form() : (new Form())->fields($this->fields);
    }

    /**
     * Determine if this is the button that stands out
     *
     * @return bool
     */
    public function isMain(): bool
    {
        return $this->main;
    }

    /**
     * Determine if the button destroys something
     *
     * @return bool
     */
    public function isDanger(): bool
    {
        return $this->danger;
    }

    /**
     * Determine if somebody sees the button
     *
     * @param object|null $user
     * @return bool
     */
    public function isVisibleFor(?object $user): bool
    {
        return $this->visible === null || (bool) ($this->visible)($user);
    }

    /**
     * Run the button and get the message
     *
     * @param array<string, mixed> $values
     * @return string
     */
    public function run(array $values = []): string
    {
        if ($this->using === null) {
            throw new \LogicException("The button \"{$this->getLabel()}\" does nothing yet. Give it a callback with using().");
        }

        $answer = ($this->using)($values);

        return is_string($answer) && $answer !== '' ? $answer : Words::of($this->success ?? ':button: done.', $this->success === null ? ['button' => $this->getLabel()] : []);
    }
}
