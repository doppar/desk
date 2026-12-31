<?php

namespace Doppar\Desk\Roles;

use Doppar\Desk\Account\Users;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\TeamAssignment;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Schema;

final class Roles
{
    public const ADMINISTRATOR = 'Administrator';

    private const CHUNK = 500;

    /**
     * @var array<int, Role>|null
     */
    private ?array $roles = null;

    /**
     * @var array<string, array<string, list<int>>>
     */
    private array $held = [];

    /**
     * @var \WeakReference<object>|null
     */
    private ?\WeakReference $request = null;

    /**
     * Determine if the application uses roles
     *
     * @return bool
     */
    public function isOn(): bool
    {
        return (bool) config('desk.roles', true) && Users::entity() !== null;
    }

    /**
     * Determine if roles decide what people may do, which starts with the first administrator
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->isOn() && array_any($this->all(), static fn(Role $role): bool => $role->isAdministrator());
    }

    /**
     * Get every role by key, in the order of their names
     *
     * @return array<int, Role>
     */
    public function all(): array
    {
        $this->follow();

        if ($this->roles !== null) {
            return $this->roles;
        }

        try {
            $rows = Role::query()->orderBy('name')->get()->all();
        } catch (\PDOException $exception) {
            if (Schema::hasTable((new Role())->getTable())) {
                throw $exception;
            }

            $rows = [];
        }

        $roles = [];

        foreach ($rows as $role) {
            $roles[(int) $role->getKey()] = $role;
        }

        return $this->roles = $roles;
    }

    /**
     * Get the roles that count for somebody, those of the whole panel and those in the company that is open
     *
     * @param object|null $user
     * @return array<int, Role>
     */
    public function of(?object $user): array
    {
        $team = $this->team();

        return $this->everywhere($user) + ($team === '' ? [] : $this->heldBy($user, $team));
    }

    /**
     * Get the roles that somebody has in the whole panel
     *
     * @param object|null $user
     * @return array<int, Role>
     */
    public function everywhere(?object $user): array
    {
        return $this->heldBy($user, '');
    }

    /**
     * Get the roles that somebody has in the company that is open
     *
     * @param object|null $user
     * @return array<int, Role>
     */
    public function here(?object $user): array
    {
        return $this->heldBy($user, app(Teams::class)->key());
    }

    /**
     * Read the roles of many people at once
     *
     * @param iterable<object> $users
     * @return void
     */
    public function load(iterable $users): void
    {
        if (!$this->isActive()) {
            return;
        }

        $people = array_filter(array_map($this->keyOf(...), is_array($users) ? $users : iterator_to_array($users, false)), static fn(?string $key): bool => $key !== null);

        foreach (array_unique(['', $this->team()]) as $team) {
            $keys = array_values(array_unique(array_filter($people, fn(string $key): bool => !isset($this->held[$team][$key]))));

            foreach (array_chunk($keys, self::CHUNK) as $some) {
                $this->read($some, $team);
            }
        }
    }

    /**
     * Determine if somebody has a role
     *
     * @param object|null $user
     * @return bool
     */
    public function has(?object $user): bool
    {
        return $this->of($user) !== [];
    }

    /**
     * Determine if somebody may do everything
     *
     * @param object|null $user
     * @return bool
     */
    public function isAdministrator(?object $user): bool
    {
        return array_any($this->of($user), static fn(Role $role): bool => $role->isAdministrator());
    }

    /**
     * Determine if somebody may do everything in the whole panel, and not only in one company
     *
     * @param object|null $user
     * @return bool
     */
    public function isAdministratorEverywhere(?object $user): bool
    {
        return array_any($this->everywhere($user), static fn(Role $role): bool => $role->isAdministrator());
    }

    /**
     * Determine if the roles that somebody has in the whole panel hold a permission
     *
     * @param object|null $user
     * @param string $permission
     * @return bool
     */
    public function grantsEverywhere(?object $user, string $permission): bool
    {
        return array_any($this->everywhere($user), static fn(Role $role): bool => $role->isAdministrator() || in_array($permission, $role->permissions(), true));
    }

    /**
     * Determine if the roles of somebody hold all of these permissions
     *
     * @param object|null $user
     * @param list<string> $permissions
     * @return bool
     */
    public function grants(?object $user, array $permissions): bool
    {
        return $this->isAdministrator($user) || array_diff($permissions, $this->permissionsOf($user)) === [];
    }

    /**
     * Determine if somebody may do at least what a role may do
     *
     * @param object|null $user
     * @param Role $role
     * @return bool
     */
    public function covers(?object $user, Role $role): bool
    {
        return $this->isAdministrator($user) || (!$role->isAdministrator() && $this->grants($user, $role->permissions()));
    }

    /**
     * Determine if somebody may change a person, who cannot be allowed to do more than they are
     *
     * @param object|null $user
     * @param object $person
     * @return bool
     */
    public function outranks(?object $user, object $person): bool
    {
        return array_all($this->of($person), fn(Role $role): bool => $this->covers($user, $role));
    }

    /**
     * Give somebody exactly these roles
     *
     * @param Model $user
     * @param list<int> $roles
     * @return void
     */
    public function assign(Model $user, array $roles): void
    {
        $key = (string) $user->getKey();
        $administrators = $this->administrators();
        $before = array_map(
            static fn(Model $row): int => (int) $row->role_id,
            array_values(Assignment::query()->where('user_id', $key)->get()->all())
        );
        $removed = array_values(array_diff($before, $roles));

        if ($removed !== []) {
            Assignment::query()->where('user_id', $key)->whereIn('role_id', $removed)->delete();
        }

        foreach (array_diff($roles, $before) as $role) {
            Assignment::create(['role_id' => $role, 'user_id' => $key]);
        }

        $this->flush();

        if (array_intersect($removed, $administrators) !== []) {
            $this->keepAdministrator();
        }
    }

    /**
     * Give somebody exactly these roles in one company
     *
     * @param Model $team
     * @param Model $user
     * @param list<int> $roles
     * @return void
     */
    public function assignIn(Model $team, Model $user, array $roles): void
    {
        $owner = ['team_id' => (string) $team->getKey(), 'user_id' => (string) $user->getKey()];
        $administrators = $this->administrators();
        $held = static fn(): Builder => TeamAssignment::query()->where('team_id', $owner['team_id'])->where('user_id', $owner['user_id']);
        $before = array_map(static fn(Model $row): int => (int) $row->role_id, array_values($held()->get()->all()));
        $removed = array_values(array_diff($before, $roles));

        if ($removed !== []) {
            $held()->whereIn('role_id', $removed)->delete();
        }

        foreach (array_diff($roles, $before) as $role) {
            TeamAssignment::create($owner + ['role_id' => $role]);
        }

        $this->flush();

        if (array_intersect($removed, $administrators) !== []
            && !TeamAssignment::query()->where('team_id', $owner['team_id'])->whereIn('role_id', $administrators)->exists()
            && !app(Access::class)->managesTeams()) {
            throw new \RuntimeException(Words::of('This is the last administrator here. Make somebody else an administrator first.'));
        }
    }

    /**
     * Get the key of a role that may do everything, or nothing when there is none yet
     *
     * @return int|null
     */
    public function administrator(): ?int
    {
        return array_find_key($this->all(), static fn(Role $role): bool => $role->isAdministrator());
    }

    /**
     * Give somebody the role that may do everything, and create it when there is none
     *
     * @param Model $user
     * @return void
     */
    public function promote(Model $user): void
    {
        $administrators = $this->administrators();

        if ($administrators === []) {
            $now = date('Y-m-d H:i:s');
            $administrators = [(int) Role::query()->insert([
                'name' => self::ADMINISTRATOR,
                'description' => 'May do everything.',
                'is_admin' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])];
        }

        $isHeld = Assignment::query()->where('user_id', (string) $user->getKey())->whereIn('role_id', $administrators)->exists();

        if (!$isHeld) {
            Assignment::create(['role_id' => $administrators[0], 'user_id' => (string) $user->getKey()]);
        }

        $this->flush();
    }

    /**
     * Take every role away from somebody who is gone
     *
     * @param string $key
     * @return void
     */
    public function forget(string $key): void
    {
        if ($this->all() !== []) {
            Assignment::query()->where('user_id', $key)->delete();
            $this->held = [];
        }
    }

    /**
     * Refuse a change that leaves nobody who may do everything
     *
     * The role is locked first, so that two people cannot remove each other at the same time.
     *
     * @return void
     * @throws \RuntimeException
     */
    public function keepAdministrator(): void
    {
        $administrators = $this->administrators();

        if ($administrators === []) {
            return;
        }

        $keys = array_map(
            static fn(Model $row): string => (string) $row->user_id,
            array_values(Assignment::query()->whereIn('role_id', $administrators)->get()->all())
        );
        $users = Users::model();

        if ($keys === [] || !$users->newQuery()->whereIn($users->getKeyName(), $keys)->exists()) {
            $this->flush();

            throw new \RuntimeException(Words::of('This is the last administrator. Make somebody else an administrator first.'));
        }
    }

    /**
     * Forget what was read, after a change
     *
     * @return void
     */
    public function flush(): void
    {
        $this->roles = null;
        $this->held = [];
    }

    /**
     * Get everything that the roles of somebody hold
     *
     * @param object|null $user
     * @return list<string>
     */
    private function permissionsOf(?object $user): array
    {
        return array_merge(...array_values(array_map(static fn(Role $role): array => $role->permissions(), $this->of($user))));
    }

    /**
     * Get the keys of the roles that may do everything, locked until the change is final
     *
     * @return list<int>
     */
    private function administrators(): array
    {
        $rows = Role::query()->where('is_admin', true)->orderBy('id')->hold()->get()->all();

        return array_map(static fn(Role $role): int => (int) $role->getKey(), array_values($rows));
    }

    /**
     * Read who has which role, in the whole panel or in one company
     *
     * @param list<string> $keys
     * @param string $team
     * @return void
     */
    private function read(array $keys, string $team): void
    {
        $query = $team === '' ? Assignment::query() : TeamAssignment::query()->where('team_id', $team);
        $rows = $query->whereIn('user_id', $keys)->get()->all();

        foreach ($keys as $key) {
            $this->held[$team][$key] = [];
        }

        foreach ($rows as $row) {
            $this->held[$team][(string) $row->user_id][] = (int) $row->role_id;
        }
    }

    /**
     * Get the roles that somebody has in the whole panel or in one company
     *
     * @param object|null $user
     * @param string $team
     * @return array<int, Role>
     */
    private function heldBy(?object $user, string $team): array
    {
        $key = $this->keyOf($user);

        if ($key === null || !$this->isActive()) {
            return [];
        }

        if (!isset($this->held[$team][$key])) {
            $this->read([$key], $team);
        }

        return array_intersect_key($this->all(), array_flip($this->held[$team][$key]));
    }

    /**
     * Get the key of the company that is open, or an empty text when there is none
     *
     * @return string
     */
    private function team(): string
    {
        $teams = app(Teams::class);

        return $teams->isOn() ? (string) $teams->current()?->getKey() : '';
    }

    /**
     * Get the key of somebody who logs in to the application
     *
     * @param object|null $user
     * @return string|null
     */
    private function keyOf(?object $user): ?string
    {
        $entity = Users::entity();

        if ($entity === null || !$user instanceof $entity || $user->getKey() === null) {
            return null;
        }

        return (string) $user->getKey();
    }

    /**
     * Forget what an earlier request read, on a server that answers many of them
     *
     * @return void
     */
    private function follow(): void
    {
        $request = app('request');

        if ($this->request?->get() !== $request) {
            $this->request = \WeakReference::create($request);
            $this->flush();
        }
    }
}
