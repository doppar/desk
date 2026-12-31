<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class PasswordField extends Field
{
    protected bool $hashed = true;

    protected int $least = 8;

    /**
     * Store the value as it is, for an entity that hashes it on its own
     *
     * @return static
     */
    public function plain(): static
    {
        $this->hashed = false;

        return $this;
    }

    /**
     * Set how many characters are needed
     *
     * @param int $least
     * @return static
     */
    public function min(int $least): static
    {
        $this->least = $least;

        return $this;
    }

    /**
     * Determine if a value is needed, which is only so for a new row
     *
     * @param bool $isNew
     * @return bool
     */
    public function isRequired(bool $isNew): bool
    {
        return $isNew && parent::isRequired($isNew);
    }

    /**
     * Determine if the field can be a part of a repeated group
     *
     * @return bool
     */
    public function isRepeatable(): bool
    {
        return false;
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'password';
    }

    /**
     * Get the HTML that shows a value before it is saved, or nothing when there is no value
     *
     * @param string|list<string> $value
     * @return string
     */
    public function preview(string|array $value): string
    {
        return $value === '' || $value === [] ? '' : '••••••••';
    }

    /**
     * Determine if an unfinished form keeps the value
     *
     * @return bool
     */
    public function isDrafted(): bool
    {
        return false;
    }

    /**
     * Get an empty value, because a password is never shown
     *
     * @param Model $record
     * @return string
     */
    public function value(Model $record): string
    {
        return '';
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return string
     */
    public function read(mixed $input): string
    {
        return is_scalar($input) ? Text::plain($input) : '';
    }

    /**
     * Get what is wrong with a value besides the validation rules
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function problem(string|array $value, Model $record): ?string
    {
        $password = $this->line($value);

        return $password !== '' && mb_strlen($password) < $this->least ? Words::count($this->least, 'Use at least :count character.', 'Use at least :count characters.') : null;
    }

    /**
     * Put the value in the row before it is saved, unless it is left empty
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        $password = $this->line($value);

        if ($password !== '') {
            $this->put($record, $this->name, $this->hashed ? app('hash')->make($password) : $password);
        }
    }

    /**
     * Get the text under the field
     *
     * @param bool $isNew
     * @return string|null
     */
    protected function hint(bool $isNew): ?string
    {
        return parent::hint($isNew) ?? match (true) {
            $isNew => null,
            $this->hashed => Words::of('Leave it empty to keep the password as it is.'),
            default => Words::of('Leave it empty to keep it as it is.'),
        };
    }

    /**
     * Get the HTML of the part that people fill in
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    protected function control(string|array $value, string $attributes): string
    {
        return '<div class="dk-input"><input data-control' . $this->attributes([
            'type' => 'password',
            'placeholder' => $this->getPlaceholder(),
            'autocomplete' => 'new-password',
        ]) . "{$attributes}><button type=\"button\" class=\"dk-input__button\" data-reveal aria-label=\"" . Text::escape(Words::of('Show the password')) . "\" aria-pressed=\"false\">" . Icon::svg('eye') . Icon::svg('eye-off') . '</button></div>';
    }

    /**
     * Determine if the page of a row shows the field
     *
     * @return bool
     */
    public function isShown(): bool
    {
        return false;
    }

    /**
     * Determine if the copy of a row takes the value over
     *
     * @return bool
     */
    public function isCopied(): bool
    {
        return false;
    }
}
