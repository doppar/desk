<?php

namespace Doppar\Desk\Generator;

final class Columns
{
    private const TITLES = ['title', 'name', 'label', 'subject', 'full_name', 'display_name', 'username', 'email', 'first_name', 'last_name', 'code', 'number', 'reference'];

    private const SECRETS = '/password|(^|_)(secret|token|otp|recovery|api_key|private_key|pin)(_|$)/';

    private const TIMES = ['created_at', 'updated_at', 'deleted_at'];

    /**
     * Get the column that names a row to people
     *
     * @param Table $table
     * @return string|null
     */
    public static function title(Table $table): ?string
    {
        $names = [];

        foreach ($table->columns as $name => $column) {
            if ($column->kind->isText() && !self::isSecret($name) && !isset($table->references[$name]) && !in_array($name, $table->keys, true)) {
                $names[Names::snake($name)] = $name;
            }
        }

        foreach (self::TITLES as $title) {
            if (isset($names[$title])) {
                return $names[$title];
            }
        }

        $short = array_filter($names, static fn(string $name): bool => $table->columns[$name]->kind === Kind::Text);
        $named = array_filter($short, static fn(string $name): bool => preg_match('/(title|name)$/', Names::snake($name)) === 1);
        $unique = array_filter($short, static fn(string $name): bool => $table->columns[$name]->isUnique);
        $needed = array_filter($short, static fn(string $name): bool => !$table->columns[$name]->isOptional());

        return array_values($named)[0] ?? array_values($unique)[0] ?? array_values($needed)[0] ?? null;
    }

    /**
     * Determine if a column holds something that nobody should read
     *
     * @param string $name
     * @return bool
     */
    public static function isSecret(string $name): bool
    {
        return preg_match(self::SECRETS, Names::snake($name)) === 1;
    }

    /**
     * Determine if a column keeps a time of the row itself
     *
     * @param string $name
     * @return bool
     */
    public static function isTime(string $name): bool
    {
        return in_array($name, self::TIMES, true);
    }

    /**
     * Determine if a table has a column with a date and time
     *
     * @param Table $table
     * @param string $name
     * @return bool
     */
    public static function isMoment(Table $table, string $name): bool
    {
        return ($table->columns[$name] ?? null)?->kind === Kind::Moment;
    }

    /**
     * Determine if the database works out the value on its own, so that nobody fills it in
     *
     * @param Column $column
     * @return bool
     */
    public static function isAutomatic(Column $column): bool
    {
        return $column->isFilled && !$column->isNow();
    }
}
