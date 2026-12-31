<?php

namespace Doppar\Desk\Account;

use Doppar\Desk\Form\FieldSanitizer;
use Doppar\Desk\Support\Words;

final class Input
{
    private const LABELS = [
        'current_password' => 'current password',
        'password' => 'password',
        'code' => 'code',
    ];

    /**
     * Get the checked values of a form
     *
     * @param array<string, mixed> $input
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public static function check(array $input, array $rules): array
    {
        $values = [];

        foreach (array_keys($rules) as $name) {
            $value = is_scalar($input[$name] ?? null) ? (string) $input[$name] : '';
            $values[$name] = str_contains($name, 'password') ? $value : trim($value);
        }

        $problems = (new FieldSanitizer($values, $rules, array_map(Words::of(...), self::LABELS)))->problems();

        if ($problems !== []) {
            throw new InvalidInput($problems);
        }

        return $values;
    }

    /**
     * Get a new password that was typed twice
     *
     * @param array<string, mixed> $input
     * @return string
     */
    public static function newPassword(array $input): string
    {
        $password = self::check($input, ['password' => 'required|min:8|max:255'])['password'];

        if (!hash_equals($password, is_string($input['password_confirmation'] ?? null) ? $input['password_confirmation'] : '')) {
            throw new InvalidInput(['password_confirmation' => Words::of('The two passwords are not the same.')]);
        }

        return $password;
    }
}
