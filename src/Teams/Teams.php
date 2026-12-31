<?php

namespace Doppar\Desk\Teams;

use Closure;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

final class Teams
{
    public const PATH = 'team';

    private ?Model $current = null;

    /**
     * @var \WeakReference<object>|null
     */
    private ?\WeakReference $request = null;

    /**
     * Determine if the panel is shared by several companies
     *
     * @return bool
     */
    public function isOn(): bool
    {
        return $this->entity() !== null;
    }

    /**
     * Get the class that stands for a company
     *
     * @return class-string<Model>|null
     */
    public function entity(): ?string
    {
        $entity = config('desk.teams.entity');

        if ($entity === null || $entity === '') {
            return null;
        }

        return is_string($entity) && is_subclass_of($entity, Model::class)
            ? $entity
            : throw new \LogicException('The "teams.entity" setting in config/desk.php has to be the class of an entity.');
    }

    /**
     * Get an empty company
     *
     * @return Model
     */
    public function model(): Model
    {
        $entity = $this->entity() ?? throw new \LogicException('Teams are turned off. Set "teams.entity" in config/desk.php first.');

        return new $entity();
    }

    /**
     * Get the name of the relation from a row to its company
     *
     * @return string
     */
    public function relation(): string
    {
        $relation = config('desk.teams.relation');

        return is_string($relation) && $relation !== '' ? $relation : lcfirst(class_basename((string) $this->entity()));
    }

    /**
     * Get the company that is open
     *
     * @return Model|null
     */
    public function current(): ?Model
    {
        $this->follow();

        return $this->current;
    }

    /**
     * Open a company until the end of the request
     *
     * @param Model $team
     * @return void
     */
    public function open(Model $team): void
    {
        if (!is_a($team, (string) $this->entity()) || $team->getKey() === null) {
            throw new \LogicException('Only a saved row of the "teams.entity" class can be opened.');
        }

        $this->follow();
        $this->current = $team;
    }

    /**
     * Run code for a company, such as a job or a command
     *
     * @template T
     * @param Model $team
     * @param Closure(): T $run
     * @return T
     */
    public function within(Model $team, Closure $run): mixed
    {
        $before = $this->current();
        $this->open($team);

        try {
            return $run();
        } finally {
            $this->current = $before;
        }
    }

    /**
     * Get the key of the company that is open, because nothing may be read without one
     *
     * @return string
     */
    public function key(): string
    {
        return (string) $this->opened()->getKey();
    }

    /**
     * Get the company that is open, or stop when there is none
     *
     * @return Model
     */
    public function opened(): Model
    {
        return $this->current() ?? throw new \LogicException('No company is open. Run this code inside Teams::within().');
    }

    /**
     * Get a name for something that every company keeps apart
     *
     * @param string $name
     * @return string
     */
    public function scoped(string $name): string
    {
        return $this->isOn() ? "team:{$this->key()}:{$name}" : $name;
    }

    /**
     * Find a company by its name in the address
     *
     * @param string $address
     * @return Model|null
     */
    public function find(string $address): ?Model
    {
        $model = $this->model();
        $column = $model->getRouteKeyName();

        if ($address === '' || ($column === $model->getKeyName() && !$this->isKey($address))) {
            return null;
        }

        $team = $model->newQuery()->where($column, $address)->first();

        return $team instanceof Model && $this->addressOf($team) === $address ? $team : null;
    }

    /**
     * Find a company by its key
     *
     * @param string $key
     * @return Model|null
     */
    public function findByKey(string $key): ?Model
    {
        $model = $this->model();
        $team = $this->isKey($key) ? $model->newQuery()->where($model->getKeyName(), $key)->first() : null;

        return $team instanceof Model ? $team : null;
    }

    /**
     * Get the name of a company in the address
     *
     * @param Model $team
     * @return string
     */
    public function addressOf(Model $team): string
    {
        $address = Text::plain($team->{$team->getRouteKeyName()});

        return $address !== '' ? $address : throw new \LogicException("The {$this->relation()} {$team->getKey()} has no \"{$team->getRouteKeyName()}\", which its address needs.");
    }

    /**
     * Determine if a text can be the key of a company, so that no database refuses to compare it
     *
     * @param string $key
     * @return bool
     */
    private function isKey(string $key): bool
    {
        return preg_match('/^([1-9]\d{0,17}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}|[0-9a-z]{26})$/Di', $key) === 1;
    }

    /**
     * Close the company of an earlier request, on a server that answers many of them
     *
     * @return void
     */
    private function follow(): void
    {
        $request = app('request');

        if ($this->request?->get() !== $request) {
            $this->request = \WeakReference::create($request);
            $this->current = null;
        }
    }
}
