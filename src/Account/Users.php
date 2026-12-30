<?php

namespace Doppar\Desk\Account;

use Phaseolies\Auth\Authable;

final class Users
{
    /**
     * Get the class of the people who log in to the application
     *
     * @return class-string<Authable>|null
     */
    public static function entity(): ?string
    {
        $entity = config('auth.actors.' . (string) config('auth.default', 'web') . '.model');

        return is_string($entity) && is_subclass_of($entity, Authable::class) ? $entity : null;
    }

    /**
     * Get a new user of the kind that logs in to the application
     *
     * @return Authable
     */
    public static function model(): Authable
    {
        $actor = (string) config('auth.default', 'web');
        $user = app((string) config("auth.actors.{$actor}.model"));

        if (!$user instanceof Authable) {
            throw new \LogicException("The model of the \"{$actor}\" actor in config/auth.php must extend " . Authable::class . '.');
        }

        return $user;
    }

    /**
     * Find a user by key
     *
     * @param string $id
     * @return Authable|null
     */
    public static function find(string $id): ?Authable
    {
        $user = self::model();
        $found = $user->newQuery()->where($user->getKeyName(), $id)->first();

        return $found instanceof Authable ? $found : null;
    }

    /**
     * Find a user by email address, or by the other name they log in with
     *
     * @param string $value
     * @param string $column
     * @return Authable|null
     */
    public static function findBy(string $value, string $column = 'email'): ?Authable
    {
        foreach (array_unique([trim($value), self::normalize($value)]) as $candidate) {
            $found = self::model()->newQuery()->where($column, $candidate)->first();

            if ($found instanceof Authable) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Determine if somebody else has an email address
     *
     * @param string $email
     * @param Authable|null $user
     * @return bool
     */
    public static function isTaken(string $email, ?Authable $user = null): bool
    {
        $owner = self::findBy($email);

        return $owner !== null && (string) $owner->getAuthIdentifier() !== (string) $user?->getAuthIdentifier();
    }

    /**
     * Get an email address the way it is stored
     *
     * @param string $email
     * @return string
     */
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Determine if the table of a user has a column
     *
     * @param Authable $user
     * @param string $column
     * @return bool
     */
    public static function has(Authable $user, string $column): bool
    {
        return array_key_exists($column, $user->getAttributes());
    }

    /**
     * Save columns that belong to the login, without the hooks of the model
     *
     * @param Authable $user
     * @param array<string, mixed> $changes
     * @return void
     */
    public static function save(Authable $user, array $changes): void
    {
        $user->newQuery()->where($user->getKeyName(), $user->getAuthIdentifier())->update($changes);

        foreach ($changes as $name => $value) {
            $user->{$name} = $value;
        }

        $user->setOriginalAttributes(array_replace($user->getOriginalAttributes(), $changes));
    }
}
