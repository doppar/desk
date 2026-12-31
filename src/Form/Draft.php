<?php

namespace Doppar\Desk\Form;

use DateTimeImmutable;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Support\Words;

final class Draft
{
    /**
     * @param array<string, mixed> $values
     * @param string $step
     * @param DateTimeImmutable|null $savedAt
     */
    public function __construct(
        public readonly array $values = [],
        public readonly string $step = '',
        public readonly ?DateTimeImmutable $savedAt = null,
    ) {}

    /**
     * Create a draft from what the browser sent, without what a draft may not hold
     *
     * @param Form $form
     * @param array<string, mixed> $input
     * @param string $step
     * @return self
     */
    public static function from(Form $form, array $input, string $step): self
    {
        $fields = array_intersect_key(self::fieldsOf($form), $input);

        return new self(array_map(static fn(Field $field): string|array => $field->read($input[$field->getName()]), $fields), $step);
    }

    /**
     * Put the values that still make sense on top of those that a new row starts with
     *
     * @param Form $form
     * @param array<string, string|list<string>> $values
     * @return array<string, string|list<string>>
     */
    public function fill(Form $form, array $values): array
    {
        $fields = array_intersect_key(self::fieldsOf($form), $this->values);

        return array_merge($values, array_map(fn(Field $field): string|array => $field->resume($this->values[$field->getName()]), $fields));
    }

    /**
     * Determine if everything is still the way the form starts
     *
     * @param Form $form
     * @return bool
     */
    public function isUntouched(Form $form): bool
    {
        $fields = array_intersect_key(self::fieldsOf($form), $this->values);

        return array_all($fields, fn(Field $field, string $name): bool => $this->values[$name] === $field->resume($field->initial()));
    }

    /**
     * Describe the draft for the browser
     *
     * @return array{saved: string, step: string}
     */
    public function describe(): array
    {
        return ['saved' => $this->savedAt === null ? '' : Words::ago($this->savedAt), 'step' => $this->step];
    }

    /**
     * Determine if the draft holds a file that waits for its form
     *
     * @param string $token
     * @return bool
     */
    public function holds(string $token): bool
    {
        return in_array($token, Uploads::tokens((string) json_encode($this->values, JSON_UNESCAPED_SLASHES)), true);
    }

    /**
     * Get the fields whose value may wait in a draft
     *
     * @param Form $form
     * @return array<string, Field>
     */
    private static function fieldsOf(Form $form): array
    {
        return array_filter($form->getFieldsFor(true), static fn(Field $field): bool => $field->isDrafted());
    }
}
