<?php

namespace Doppar\Desk\Teams;

use Closure;
use Doppar\Desk\Account\Users;
use Doppar\Desk\DeskManager;
use Doppar\Desk\History\Change;
use Doppar\Desk\Media\Media;
use Doppar\Desk\Pages\Setting;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\RoleResource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

final class Boundary
{
    /**
     * @var array<string, array{related: Model, key: string, column: string}>
     */
    private array $steps = [];

    /**
     * @param Teams $teams
     * @param Members $members
     * @param Access $access
     */
    public function __construct(
        private readonly Teams $teams,
        private readonly Members $members,
        private readonly Access $access,
    ) {}

    /**
     * Keep only the rows of the company that is open
     *
     * This is the one place that separates companies, so every query of the panel has to pass it.
     *
     * @param Builder $query
     * @param Resource|null $resource
     * @return Builder
     */
    public function limit(Builder $query, ?Resource $resource = null): Builder
    {
        if (!$this->teams->isOn() || ($resource !== null && $this->isOverview($resource))) {
            return $query;
        }

        $model = $query->getModel();

        if ($model instanceof Role || $model instanceof Setting || $this->isShared($model, $resource)) {
            return $query;
        }

        $key = $this->teams->key();
        self::group($query);

        match (true) {
            is_a($model, (string) $this->teams->entity()) => $query->where("{$model->getTable()}.{$model->getKeyName()}", $this->currentKey()),
            $this->isPerson($model) => $this->members->limit($query, $key),
            $model instanceof Media, $model instanceof Invitation => $query->where("{$model->getTable()}.team_id", $key),
            $model instanceof Change => $this->limitChanges($query, $key),
            default => $this->follow($query, $this->pathOf($model, $resource)),
        };

        return $query;
    }

    /**
     * Keep only the related rows of the company that is open, for rows that passed the limit themselves
     *
     * People keep their names on the rows they made, also when they are not in the company any more.
     *
     * @param Builder $related
     * @param Model $from
     * @return Builder
     */
    public function limitRelated(Builder $related, Model $from): Builder
    {
        return !$this->teams->isOn() || is_a($from, (string) $this->teams->entity()) || $this->isPerson($related->getModel()) ? $related : $this->limit($related);
    }

    /**
     * Keep only the rows of the company that is open, for rows that belong to one
     *
     * People and the companies themselves are compared with all others, because they share one list.
     *
     * @param Builder $query
     * @param Resource|null $resource
     * @return Builder
     */
    public function limitOwned(Builder $query, ?Resource $resource = null): Builder
    {
        return $this->hasPath($query->getModel(), $resource) ? $this->limit($query, $resource) : $query;
    }

    /**
     * Get the limit for the related rows of an entity, or nothing when there is one company only
     *
     * @param Model $from
     * @return Closure(Builder): Builder|null
     */
    public function forRelated(Model $from): ?Closure
    {
        return $this->teams->isOn() ? fn(Builder $related): Builder => $this->limitRelated($related, $from) : null;
    }

    /**
     * Determine if a related row may be named beside a row, whichever company is open
     *
     * @param Model $record
     * @param Model $related
     * @return bool
     */
    public function agree(Model $record, Model $related): bool
    {
        if (!$this->teams->isOn() || is_a($record, (string) $this->teams->entity()) || $this->isPerson($related)) {
            return true;
        }

        $isKept = $related instanceof Media || $related instanceof Invitation || $related instanceof Change;

        if (!$isKept && !is_a($related, (string) $this->teams->entity()) && !$this->hasPath($related, null)) {
            return true;
        }

        $owner = $this->ownerOf($related);

        return $owner !== null && $owner === $this->ownerOf($record);
    }

    /**
     * Put a row in the company that is open, or refuse one that belongs to no company or to another one
     *
     * @param Model $record
     * @param Resource|null $resource
     * @return void
     * @throws \RuntimeException
     */
    public function claim(Model $record, ?Resource $resource = null): void
    {
        $column = $this->columnOf($record, $resource);

        if ($column !== null) {
            $record->{$column} = $this->currentValue($record, $resource);
        } elseif (!$this->isOwned($record, $resource)) {
            throw new \RuntimeException(Words::of('This has to belong to something of the :team that is open.', ['team' => Words::inside($this->noun())]));
        }
    }

    /**
     * Get the column of a row that holds its company, or nothing when it has none of its own
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return string|null
     */
    public function columnOf(Model $model, ?Resource $resource = null): ?string
    {
        if (!$this->hasPath($model, $resource)) {
            return null;
        }

        $path = $this->pathOf($model, $resource);

        return str_contains($path, '.') ? null : $this->step(new $model(), $path)['column'];
    }

    /**
     * Get the column and the value that the rows of the company that is open have, or nothing when they have none of their own
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return array{column: string, value: mixed}|null
     */
    public function ownerFor(Model $model, ?Resource $resource = null): ?array
    {
        $column = $this->columnOf($model, $resource);

        return $column === null ? null : ['column' => $column, 'value' => $this->currentValue($model, $resource)];
    }

    /**
     * Get the relation of a row that leads to its company, or nothing when it has none of its own
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return string|null
     */
    public function relationOf(Model $model, ?Resource $resource = null): ?string
    {
        return $this->columnOf($model, $resource) === null ? null : $this->pathOf($model, $resource);
    }

    /**
     * Get the columns that keep an order apart for each company
     *
     * @param Model $model
     * @param Resource $resource
     * @param list<string> $within
     * @return list<string>
     */
    public function orderWithin(Model $model, Resource $resource, array $within): array
    {
        if (!$this->hasPath($model, $resource)) {
            return $within;
        }

        $column = $this->columnOf($model, $resource);

        if ($column === null && $within === []) {
            throw new \LogicException('The order of ' . $resource->origin()::class . ' has to stay inside one ' . $this->teams->relation() . '. Name the column of the row above it in the second argument of reorderable().');
        }

        return $column === null || in_array($column, $within, true) ? $within : [$column, ...$within];
    }

    /**
     * Get the company to write down beside something that the panel keeps about a resource
     *
     * @param Resource $resource
     * @param Model|null $record
     * @return string|null
     */
    public function mark(Resource $resource, ?Model $record = null): ?string
    {
        if ($this->isTeam($resource) && $record !== null) {
            return (string) $record->getKey();
        }

        return $this->isCentral($resource) || $this->isSharedResource($resource) ? null : $this->teams->key();
    }

    /**
     * Determine if the current user may do something in the company that is open, before the roles are asked
     *
     * @param Resource $resource
     * @param string $action
     * @param Model|null $record
     * @return bool
     */
    public function permits(Resource $resource, string $action, ?Model $record = null): bool
    {
        if (!$this->teams->isOn()) {
            return true;
        }

        if ($this->teams->current() === null) {
            return false;
        }

        if ($this->access->managesTeams()) {
            return $record === null || $this->isHere($record, $resource);
        }

        return match (true) {
            $this->isCentral($resource) => false,
            $this->isTeam($resource) => in_array($action, ['view', 'update', 'history', 'undo'], true) && ($record === null || $this->isHere($record, $resource)),
            $this->isSharedResource($resource) => in_array($action, ['view', 'export', 'history'], true) || $this->access->isGrantedEverywhere("{$resource->slug()}.{$action}"),
            default => $record === null || $this->isHere($record, $resource),
        };
    }

    /**
     * Determine if a resource is about the whole panel, such as its roles and everybody who can log in
     *
     * @param Resource $resource
     * @return bool
     */
    public function isCentral(Resource $resource): bool
    {
        $origin = $resource->origin();

        return $this->teams->isOn() && ($origin instanceof RoleResource || (!$origin instanceof MemberResource && $origin->entity() === Users::entity()));
    }

    /**
     * Determine if a resource shows the companies
     *
     * @param Resource $resource
     * @return bool
     */
    public function isTeam(Resource $resource): bool
    {
        return $this->teams->isOn() && is_a($resource->entity(), (string) $this->teams->entity(), true);
    }

    /**
     * Get the name of one company, such as "Company"
     *
     * @return string
     */
    public function noun(): string
    {
        return $this->resource()->singular();
    }

    /**
     * Get the resource of the companies
     *
     * @return Resource
     */
    public function resource(): Resource
    {
        return array_find($this->desk()->all(), $this->isTeam(...)) ?? new TeamResource();
    }

    /**
     * Determine if a resource shows its rows without regard to the company, to somebody who may see them all
     *
     * @param Resource $resource
     * @return bool
     */
    private function isOverview(Resource $resource): bool
    {
        return $this->isCentral($resource) || ($this->isTeam($resource) && $this->access->managesTeams());
    }

    /**
     * Determine if a row that was read already is one of the company that is open
     *
     * @param Model $record
     * @param Resource $resource
     * @return bool
     */
    private function isHere(Model $record, Resource $resource): bool
    {
        if ($record->getKey() === null || $this->isOverview($resource)) {
            return true;
        }

        if ($this->isTeam($resource)) {
            return (string) $record->getKey() === $this->teams->key();
        }

        $isKept = $record instanceof Media || $record instanceof Invitation;
        $column = $isKept ? ($this->isSharedResource($resource) ? null : 'team_id') : $this->columnOf($record, $resource);
        $values = $column === null ? [] : $record->getAttributes();

        return $column === null || !array_key_exists($column, $values)
            || (string) $values[$column] === ($isKept ? $this->teams->key() : (string) $this->currentValue($record, $resource));
    }

    /**
     * Determine if a row leads to the company that is open, according to its values now
     *
     * @param Model $record
     * @param Resource|null $resource
     * @return bool
     */
    private function isOwned(Model $record, ?Resource $resource): bool
    {
        if (!$this->hasPath($record, $resource)) {
            return true;
        }

        [$relation, $rest] = explode('.', $this->pathOf($record, $resource), 2);
        $step = $this->step(new $record(), $relation);
        $value = $record->getAttributes()[$step['column']] ?? null;

        if ($value === null) {
            return false;
        }

        $above = $step['related']->newQuery()->withoutSoftDeleteScope()->where($step['key'], $value);

        return $this->follow($above, $rest)->exists();
    }

    /**
     * Get the key of the company that a row belongs to, or nothing when it has none
     *
     * @param Model $record
     * @return string|null
     */
    private function ownerOf(Model $record): ?string
    {
        if (is_a($record, (string) $this->teams->entity())) {
            return (string) $record->getKey();
        }

        if ($record instanceof Media || $record instanceof Invitation || $record instanceof Change) {
            return $record->getAttributes()['team_id'] ?? null;
        }

        if (!$this->hasPath($record, null)) {
            return null;
        }

        foreach (explode('.', $this->pathOf($record, null)) as $relation) {
            $step = $this->step(new $record(), $relation);
            $value = $record->getAttributes()[$step['column']] ?? null;
            $isLast = is_a($step['related'], (string) $this->teams->entity());

            if ($value === null || ($isLast && $step['key'] === $step['related']->getKeyName())) {
                return $value === null ? null : (string) $value;
            }

            $above = $step['related']->newQuery()->withoutSoftDeleteScope()->where($step['key'], $value)->first();

            if (!$above instanceof Model) {
                return null;
            }

            $record = $above;
        }

        return (string) $record->getKey();
    }

    /**
     * Determine if the rows of an entity belong to a company through a relation
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return bool
     */
    private function hasPath(Model $model, ?Resource $resource): bool
    {
        return $this->teams->isOn()
            && !$this->isPerson($model)
            && !is_a($model, (string) $this->teams->entity())
            && !$model instanceof Role && !$model instanceof Setting && !$model instanceof Media && !$model instanceof Change && !$model instanceof Invitation
            && !$this->isShared($model, $resource);
    }

    /**
     * Determine if every company sees the same rows of an entity
     *
     * Without a resource that says so, only an entity that has no relation to a company is shared.
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return bool
     */
    private function isShared(Model $model, ?Resource $resource): bool
    {
        $resources = $this->resourcesOf($model, $resource);

        if ($resources !== []) {
            return array_all($resources, $this->isSharedResource(...));
        }

        return !$model instanceof Media && !$model instanceof Change && !$model instanceof Invitation
            && !$this->isPerson($model) && !is_a($model, (string) $this->teams->entity())
            && !method_exists($model, $this->teams->relation());
    }

    /**
     * Determine if every company sees the same rows of a resource
     *
     * @param Resource $resource
     * @return bool
     */
    private function isSharedResource(Resource $resource): bool
    {
        return $resource->origin()->isShared();
    }

    /**
     * Get the relations from the rows of an entity to their company, such as "company" or "post.company"
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return string
     */
    private function pathOf(Model $model, ?Resource $resource): string
    {
        $owned = array_find($this->resourcesOf($model, $resource), fn(Resource $some): bool => !$this->isSharedResource($some));

        return $owned?->origin()->teamPath() ?? $this->teams->relation();
    }

    /**
     * Get the resources of an entity, or the one that asks
     *
     * @param Model $model
     * @param Resource|null $resource
     * @return list<Resource>
     */
    private function resourcesOf(Model $model, ?Resource $resource): array
    {
        if ($resource !== null) {
            return [$resource];
        }

        return array_values(array_filter($this->desk()->all(), static fn(Resource $some): bool => $some->entity() === $model::class && !$some instanceof MemberResource));
    }

    /**
     * Add the conditions that lead from the rows of a query to the company that is open
     *
     * @param Builder $query
     * @param string $path
     * @return Builder
     */
    private function follow(Builder $query, string $path): Builder
    {
        [$relation, $rest] = array_pad(explode('.', $path, 2), 2, null);
        $model = $query->getModel();
        $step = $this->step(new $model(), (string) $relation);
        $column = "{$model->getTable()}.{$step['column']}";

        if ($rest === null) {
            if (!is_a($step['related'], (string) $this->teams->entity())) {
                throw new \LogicException("The relation \"{$relation}\" of " . $model::class . ' does not lead to ' . $this->teams->entity() . '.');
            }

            return $query->where($column, $this->teams->opened()->{$step['key']});
        }

        $above = $step['related']->newQuery()->withoutSoftDeleteScope();

        return $query->whereIn($column, $this->follow($above, $rest)->select($step['key']));
    }

    /**
     * Get one step on the way from a row to its company
     *
     * @param Model $model
     * @param string $relation
     * @return array{related: Model, key: string, column: string}
     */
    private function step(Model $model, string $relation): array
    {
        $name = $model::class . ".{$relation}";

        if (isset($this->steps[$name])) {
            return $this->steps[$name];
        }

        if (!method_exists($model, $relation)) {
            throw new \LogicException($model::class . " has no relation \"{$relation}\", so nobody knows which " . $this->teams->relation() . ' its rows belong to. Add the relation, name another one in the $team property of its resource, or set $shared to true when every ' . $this->teams->relation() . ' may see the same rows.');
        }

        $model->{$relation}();
        $related = $model->getLastRelatedModel();

        if ($model->getLastRelationType() !== 'bindTo' || !is_subclass_of($related, Model::class)) {
            throw new \LogicException("The relation \"{$relation}\" of " . $model::class . ' has to be defined with bindTo, because a row belongs to one ' . $this->teams->relation() . '.');
        }

        return $this->steps[$name] = ['related' => new $related(), 'key' => $model->getLastForeignKey(), 'column' => $model->getLastLocalKey()];
    }

    /**
     * Get the value that puts a row in the company that is open
     *
     * @param Model $record
     * @param Resource|null $resource
     * @return mixed
     */
    private function currentValue(Model $record, ?Resource $resource): mixed
    {
        $step = $this->step(new $record(), $this->pathOf($record, $resource));

        return $this->teams->opened()->{$step['key']};
    }

    /**
     * Get the key of the company that is open in the type of the database
     *
     * @return mixed
     */
    private function currentKey(): mixed
    {
        $team = $this->teams->opened();

        return $team->{$team->getKeyName()};
    }

    /**
     * Keep the changes of the company that is open, and those of rows that every company sees
     *
     * @param Builder $query
     * @param string $key
     * @return void
     */
    private function limitChanges(Builder $query, string $key): void
    {
        $shared = array_keys(array_filter(
            [...$this->desk()->all(), ...$this->desk()->settings()],
            fn(Resource $resource): bool => $this->isSharedResource($resource) || ($this->isCentral($resource) && $this->access->managesTeams())
        ));
        $table = $query->getModel()->getTable();

        $query->whereNested(static fn(Builder $any): Builder => $any
            ->where("{$table}.team_id", $key)
            ->orWhere(static fn(Builder $open): Builder => $open->whereNull("{$table}.team_id")->whereIn("{$table}.resource", $shared)));
    }

    /**
     * Determine if an entity is one of the people who log in
     *
     * @param Model $model
     * @return bool
     */
    private function isPerson(Model $model): bool
    {
        $entity = Users::entity();

        return $entity !== null && $model instanceof $entity;
    }

    /**
     * Put the conditions of a query between brackets, so that an "or" in them cannot step over the limit
     *
     * @param Builder $query
     * @return void
     */
    private static function group(Builder $query): void
    {
        Closure::bind(static fn(Builder $builder): Builder => $builder->groupConditions(), null, Builder::class)($query);
    }

    /**
     * Get the panel
     *
     * @return DeskManager
     */
    private function desk(): DeskManager
    {
        return app(DeskManager::class);
    }
}
