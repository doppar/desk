<?php

namespace Doppar\Desk\Support;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Account\EmailVerification;
use Doppar\Desk\Account\Users;
use Doppar\Desk\Page;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Teams\Boundary;
use Doppar\Desk\Teams\MemberResource;
use Doppar\Desk\Teams\Members;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Auth\Authable;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Auth;

class Access
{
    /**
     * @param Authorizer $guard
     * @param Roles $roles
     */
    public function __construct(
        protected readonly Authorizer $guard,
        protected readonly Roles $roles,
    ) {}

    /**
     * Determine if the current user may open the panel
     *
     * @return bool
     */
    public function canOpen(): bool
    {
        return $this->isAllowed() && !EmailVerification::isPending($this->user());
    }

    /**
     * Determine if the current user has the ability to open the panel
     *
     * A role opens the panel as well, unless the application defines the ability itself.
     *
     * @return bool
     */
    public function isAllowed(): bool
    {
        if ($this->user() instanceof Authable && Auth::check() && !app('auth')->isSessionCurrent()) {
            return false;
        }

        $ability = config('desk.ability', 'viewDesk');

        if (!is_string($ability) || $ability === '') {
            return false;
        }

        return $this->guard->allows($ability) || (!$this->isDefined($ability) && ($this->roles->has($this->user()) || $this->mayJoin()));
    }

    /**
     * Determine if the current user may open the panel to work in a company or to create one
     *
     * @return bool
     */
    protected function mayJoin(): bool
    {
        $user = $this->user();

        return $user instanceof Authable && app(Teams::class)->isOn()
            && ($this->mayRegisterTeam() || app(Members::class)->has($user) || app(Members::class)->isInvited($user));
    }

    /**
     * Determine if people may create a company themselves
     *
     * @return bool
     */
    protected function mayRegisterTeam(): bool
    {
        return filter_var(config('desk.teams.registration', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Determine if the current user may create a company
     *
     * @return bool
     */
    public function mayCreateTeam(): bool
    {
        return app(Teams::class)->isOn() && $this->user() instanceof Model && ($this->mayRegisterTeam() || $this->managesTeams());
    }

    /**
     * Determine if the current user may open every company and change what they share
     *
     * @return bool
     */
    public function managesTeams(): bool
    {
        $ability = config('desk.teams.ability', 'manageTeams');

        return $this->user() !== null && app(Teams::class)->isOn() && (is_string($ability) && $ability !== '' && $this->isDefined($ability)
            ? $this->guard->allows($ability)
            : $this->roles->isAdministratorEverywhere($this->user()));
    }

    /**
     * Determine if the current user may open a company
     *
     * @param Model $team
     * @return bool
     */
    public function mayOpenTeam(Model $team): bool
    {
        return $this->managesTeams() || app(Members::class)->has($this->user(), $team);
    }

    /**
     * Determine if the roles for the whole panel allow something
     *
     * @param string $permission
     * @return bool
     */
    public function isGrantedEverywhere(string $permission): bool
    {
        return $this->roles->isActive() && $this->roles->grantsEverywhere($this->user(), $permission);
    }

    /**
     * Get the current user
     *
     * @return object|null
     */
    public function user(): ?object
    {
        $user = $this->guard->resolveUser();

        return is_object($user) ? $user : null;
    }

    /**
     * Determine if the current user may do something with a resource or with one of its rows
     *
     * The roles of the user have to allow it. After that an ability such as "posts.delete" decides, or the policy of the entity.
     * A rule that needs a row allows the resource as a whole, because it is asked again for each row.
     *
     * @param Resource $resource
     * @param string $action
     * @param Model|null $record
     * @return bool
     */
    public function allows(Resource $resource, string $action, ?Model $record = null): bool
    {
        if (!$this->canOpen() || !$resource->permits($action) || !app(Boundary::class)->permits($resource, $action, $record)) {
            return false;
        }

        $ability = "{$resource->slug()}.{$action}";

        if (!$this->isGranted($ability) || ($record !== null && $action !== 'view' && !$this->mayManage($record))) {
            return false;
        }

        if ($record === null && $this->needsRecord($resource, $action)) {
            return true;
        }

        if ($this->isDefined($ability)) {
            return $record === null ? $this->guard->allows($ability) : $this->guard->allows($ability, $record);
        }

        $policy = $this->policy($resource);

        if ($policy === null || !method_exists($policy, $action)) {
            return true;
        }

        return $this->guard->allows($action, $record ?? $resource->entity());
    }

    /**
     * Determine if the current user may start a new row from one that exists
     *
     * @param Resource $resource
     * @param Model $record
     * @return bool
     */
    public function mayDuplicate(Resource $resource, Model $record): bool
    {
        return $resource->isDuplicable() && $this->allows($resource, 'create') && $this->allows($resource, 'view', $record);
    }

    /**
     * Determine if the current user may do something that belongs to no resource, such as "dashboard.revenue"
     *
     * @param string $ability
     * @return bool
     */
    public function allowsAbility(string $ability): bool
    {
        return $this->canOpen() && $this->isGranted($ability) && (!$this->isDefined($ability) || $this->guard->allows($ability));
    }

    /**
     * Determine if the current user may do something on a page of your own
     *
     * @param Page $page
     * @param string $action
     * @return bool
     */
    public function allowsPage(Page $page, string $action): bool
    {
        return $this->allowsAbility("{$page->slug()}.{$action}");
    }

    /**
     * Determine if the current user may give somebody a role
     *
     * @param Role $role
     * @return bool
     */
    public function mayGive(Role $role): bool
    {
        return $this->roles->covers($this->user(), $role);
    }

    /**
     * Determine if the roles of the current user allow something, or if roles are not used yet
     *
     * @param string $permission
     * @return bool
     */
    public function isGranted(string $permission): bool
    {
        return !$this->roles->isActive() || $this->roles->grants($this->user(), [$permission]);
    }

    /**
     * Determine if the current user may change a row that decides what people may do
     *
     * Nobody can change a person or a role that may do more than they may do themselves.
     *
     * @param Model $record
     * @return bool
     */
    protected function mayManage(Model $record): bool
    {
        if ($record instanceof Role) {
            return !$record->isAdministrator() && $this->mayGive($record);
        }

        $entity = Users::entity();

        return $entity === null || !$record instanceof $entity || $this->roles->outranks($this->user(), $record);
    }

    /**
     * Determine if the application defines an ability
     *
     * @param string $ability
     * @return bool
     */
    protected function isDefined(string $ability): bool
    {
        return $this->guard->hasAbility($ability) || $this->guard->matchWildcard($ability) !== null;
    }

    /**
     * Determine if the rule for an action can only be asked about a row
     *
     * @param Resource $resource
     * @param string $action
     * @return bool
     */
    public function needsRecord(Resource $resource, string $action): bool
    {
        $ability = "{$resource->slug()}.{$action}";

        if ($this->isDefined($ability)) {
            $rule = $this->guard->abilities()[$ability] ?? null;

            return is_callable($rule) && (new \ReflectionFunction($rule(...)))->getNumberOfRequiredParameters() > 1;
        }

        $policy = $this->policy($resource);

        return $policy !== null && method_exists($policy, $action) && (new \ReflectionMethod($policy, $action))->getNumberOfParameters() > 1;
    }

    /**
     * Get the current user's key
     *
     * @return string|null
     */
    public function userId(): ?string
    {
        $user = $this->user();
        $id = $user instanceof Model ? $user->getKey() : $user->id ?? null;

        return $id === null ? null : (string) $id;
    }

    /**
     * Get the name of the current user
     *
     * @return string
     */
    public function userName(): string
    {
        $user = $this->user();

        return Text::plain($user->name ?? $user->email ?? '');
    }

    /**
     * Get the policy of the entity of a resource
     *
     * @param Resource $resource
     * @return object|string|null
     */
    protected function policy(Resource $resource): object|string|null
    {
        if ($resource->origin() instanceof MemberResource) {
            return null;
        }

        foreach ($this->guard->policies() as $entity => $policy) {
            if (is_a($resource->entity(), (string) $entity, true)) {
                return $policy;
            }
        }

        return null;
    }
}
