<?php

namespace Doppar\Desk\Support;

use Doppar\Authorizer\Authorizer;
use Doppar\Desk\Account\EmailVerification;
use Doppar\Desk\Resource;
use Phaseolies\Auth\Authable;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Auth;

class Access
{
    /**
     * @param Authorizer $guard
     */
    public function __construct(protected readonly Authorizer $guard) {}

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
     * @return bool
     */
    public function isAllowed(): bool
    {
        if ($this->user() instanceof Authable && Auth::check() && !app('auth')->isSessionCurrent()) {
            return false;
        }

        $ability = config('desk.ability', 'viewDesk');

        return is_string($ability) && $ability !== '' && $this->guard->allows($ability);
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
     * An ability such as "posts.delete" decides first, then the policy of the entity.
     *
     * @param Resource $resource
     * @param string $action
     * @param Model|null $record
     * @return bool
     */
    public function allows(Resource $resource, string $action, ?Model $record = null): bool
    {
        if (!$this->canOpen() || !$resource->permits($action)) {
            return false;
        }

        $ability = "{$resource->slug()}.{$action}";
        $isDefined = $this->guard->hasAbility($ability) || $this->guard->matchWildcard($ability) !== null;

        if ($isDefined) {
            return $record === null ? $this->guard->allows($ability) : $this->guard->allows($ability, $record);
        }

        $policy = $this->policy($resource);

        if ($policy === null || !method_exists($policy, $action)) {
            return true;
        }

        return $this->guard->allows($action, $record ?? $resource->entity());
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
        foreach ($this->guard->policies() as $entity => $policy) {
            if (is_a($resource->entity(), (string) $entity, true)) {
                return $policy;
            }
        }

        return null;
    }
}
