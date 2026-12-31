<?php

namespace Doppar\Desk\Teams;

use Doppar\Desk\Account\Users;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Table;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class Members
{
    private const LISTED = 1000;

    /**
     * @param Teams $teams
     * @param Roles $roles
     */
    public function __construct(
        private readonly Teams $teams,
        private readonly Roles $roles,
    ) {}

    /**
     * Determine if somebody is in a company, or in any company
     *
     * @param object|null $user
     * @param Model|null $team
     * @return bool
     */
    public function has(?object $user, ?Model $team = null): bool
    {
        $key = $user instanceof Model ? $user->getKey() : null;

        if ($key === null) {
            return false;
        }

        $query = Membership::query()->where('user_id', (string) $key);

        if ($team !== null) {
            $query->where('team_id', (string) $team->getKey());
        }

        return $this->read(static fn(): bool => $query->exists());
    }

    /**
     * Get the companies of somebody
     *
     * @param Model $user
     * @return Builder
     */
    public function teamsOf(Model $user): Builder
    {
        $rows = $this->read(static fn(): array => Membership::query()->where('user_id', (string) $user->getKey())->get()->all());
        $keys = array_map(static fn(Model $row): string => (string) $row->team_id, array_values($rows));
        $team = $this->teams->model();

        return $team->newQuery()->whereIn($team->getKeyName(), $this->typed($keys));
    }

    /**
     * Add somebody to a company, with these roles when they are given
     *
     * @param Model $team
     * @param Model $user
     * @param list<int>|null $roles
     * @return void
     */
    public function add(Model $team, Model $user, ?array $roles = null): void
    {
        $this->atomically(function () use ($team, $user, $roles): void {
            if (!$this->has($user, $team)) {
                Membership::create(['team_id' => (string) $team->getKey(), 'user_id' => (string) $user->getKey()]);
            }

            if ($roles !== null) {
                $this->roles->assignIn($team, $user, $roles);
            }
        });
    }

    /**
     * Put the person who created a company in it, as its administrator when roles are used
     *
     * @param Model $team
     * @param Model $user
     * @return void
     */
    public function start(Model $team, Model $user): void
    {
        $administrator = $this->roles->isActive() ? $this->roles->administrator() : null;
        $this->add($team, $user, $administrator === null ? null : [$administrator]);
    }

    /**
     * Determine if a company invited somebody who did not answer yet
     *
     * @param Model $user
     * @return bool
     */
    public function isInvited(Model $user): bool
    {
        return Invitation::query()->where('email', Users::normalize((string) $user->email))->where('expires_at', '>', date('Y-m-d H:i:s'))->exists();
    }

    /**
     * Take somebody out of a company, with the roles they have there
     *
     * @param Model $team
     * @param Model $user
     * @return void
     */
    public function remove(Model $team, Model $user): void
    {
        $this->atomically(function () use ($team, $user): void {
            $this->roles->assignIn($team, $user, []);
            Membership::query()->where('team_id', (string) $team->getKey())->where('user_id', (string) $user->getKey())->delete();
        });
    }

    /**
     * Forget somebody who is gone
     *
     * @param string $userId
     * @return void
     */
    public function forgetUser(string $userId): void
    {
        if (Table::exists(new Membership())) {
            TeamAssignment::query()->where('user_id', $userId)->delete();
            Membership::query()->where('user_id', $userId)->delete();
            $this->roles->flush();
        }
    }

    /**
     * Forget who is in a company that is gone
     *
     * @param string $teamId
     * @return void
     */
    public function forgetTeam(string $teamId): void
    {
        foreach ([TeamAssignment::class, Membership::class, Invitation::class] as $entity) {
            $entity::query()->where('team_id', $teamId)->delete();
        }

        $this->roles->flush();
    }

    /**
     * Keep only the people of a company in a query
     *
     * A short list is written out, which lets the database use the primary key of the people.
     *
     * @param Builder $people
     * @param string $teamId
     * @return void
     */
    public function limit(Builder $people, string $teamId): void
    {
        $model = $people->getModel();
        $column = "{$model->getTable()}.{$model->getKeyName()}";
        $rows = $this->read(static fn(): array => Membership::query()->select(['user_id'])->where('team_id', $teamId)->limit(self::LISTED + 1)->get()->all());
        $keys = $this->typed(array_map(static fn(Model $row): string => (string) $row->user_id, array_values($rows)));

        if (count($keys) <= self::LISTED) {
            $people->whereIn($column, $keys);

            return;
        }

        $quote = $people->quoteIdentifier(...);
        $key = $quote('user_id');
        $type = match (true) {
            !is_int($keys[0]) => null,
            $people->getDriver() === 'mysql' => 'UNSIGNED',
            default => 'BIGINT',
        };
        $key = $type === null ? $key : "CAST({$key} AS {$type})";

        $people->whereRaw("{$quote($column)} IN (SELECT {$key} FROM {$quote((new Membership())->getTable())} WHERE {$quote('team_id')} = ?)", [$teamId]);
    }

    /**
     * Write keys in the type of the database
     *
     * @param list<string> $keys
     * @return list<int|string>
     */
    private function typed(array $keys): array
    {
        return array_all($keys, static fn(string $key): bool => preg_match('/^[1-9]\d{0,17}$/D', $key) === 1) ? array_map(intval(...), $keys) : $keys;
    }

    /**
     * Read who is in a company, and explain what to do when the tables are missing
     *
     * @template T
     * @param \Closure(): T $read
     * @return T
     */
    private function read(\Closure $read): mixed
    {
        try {
            return $read();
        } catch (\PDOException $exception) {
            throw Table::exists(new Membership()) ? $exception : new \LogicException('The tables for teams are missing. Run "php pool migrate" first.', 0, $exception);
        }
    }

    /**
     * Change several tables completely or not at all
     *
     * @param \Closure(): void $change
     * @return void
     */
    private function atomically(\Closure $change): void
    {
        (new Database((new Membership())->getConnectionName()))->transaction($change);
    }
}
