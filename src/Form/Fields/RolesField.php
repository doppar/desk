<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Pages\Answers;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Entity\Model;

class RolesField extends MultiSelectField
{
    private bool $isOfTeam = false;

    /**
     * Give roles that count only in the company that is open
     *
     * @return static
     */
    public function ofTeam(): static
    {
        $this->isOfTeam = true;

        return $this;
    }

    /**
     * Determine if the field is offered, which is so when roles are used
     *
     * @param bool $isNew
     * @return bool
     */
    public function isOffered(bool $isNew): bool
    {
        return parent::isOffered($isNew) && app(Roles::class)->isActive();
    }

    /**
     * Determine if the current user cannot change the roles of people
     *
     * @return bool
     */
    public function isLocked(): bool
    {
        if ($this->isOfTeam) {
            return parent::isLocked();
        }

        $resource = app(DeskManager::class)->roles();

        return parent::isLocked() || $resource === null || !app(Access::class)->allows($resource, 'assign');
    }

    /**
     * Determine if the field can be a part of a repeated group
     *
     * @return bool
     */
    public function isRepeatable(): bool
    {
        return false;
    }

    /**
     * Get the roles of a user
     *
     * @param Model $record
     * @return list<string>
     */
    public function value(Model $record): array
    {
        $roles = app(Roles::class);

        return $this->read(array_keys($this->isOfTeam ? $roles->here($record) : $roles->everywhere($record)));
    }

    /**
     * Bring what the browser sent into the order of the roles
     *
     * @param mixed $input
     * @return list<string>
     */
    public function read(mixed $input): array
    {
        $this->options = array_map(static fn(Role $role): string => (string) $role->name, app(Roles::class)->all());

        return parent::read($input);
    }

    /**
     * Get what is wrong with a value besides the validation rules
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function problem(string|array $value, Model $record): ?string
    {
        $before = $record->getKey() === null ? [] : $this->value($record);
        $changed = [...array_diff((array) $value, $before), ...array_diff($before, (array) $value)];
        $roles = array_intersect_key(app(Roles::class)->all(), array_flip($changed));

        return parent::problem($value, $record) ?? (array_all($roles, app(Access::class)->mayGive(...))
            ? null
            : Words::of('You cannot give or take a role that allows more than you may do yourself.'));
    }

    /**
     * Leave the row as it is, because roles have a table of their own, unless a button only asks for them
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        if ($record instanceof Answers) {
            parent::fill($record, $value, $isNew);
        }
    }

    /**
     * Save the roles after the user is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @return void
     */
    public function store(Model $record, string|array $value): void
    {
        $roles = array_map(intval(...), $this->read($value));

        match (true) {
            $record instanceof Answers => null,
            $this->isOfTeam => app(Roles::class)->assignIn(app(Teams::class)->opened(), $record, $roles),
            default => app(Roles::class)->assign($record, $roles),
        };
    }

    /**
     * Get the HTML of the field
     *
     * @param string|list<string> $value
     * @param bool $isNew
     * @return string
     */
    public function html(string|array $value, bool $isNew): string
    {
        $this->locked = $this->isLocked();

        return parent::html($value, $isNew);
    }

    /**
     * Get the HTML of the part that people fill in, with the roles that the current user may give
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    protected function control(string|array $value, string $attributes): string
    {
        $all = app(Roles::class)->all();
        $access = app(Access::class);
        $this->options = array_filter(
            $this->options,
            static fn(int|string $key): bool => in_array((string) $key, (array) $value, true) || $access->mayGive($all[(int) $key]),
            ARRAY_FILTER_USE_KEY
        );

        return parent::control($value, $attributes);
    }

    /**
     * Determine if a file can fill the field
     *
     * @return bool
     */
    public function isImportable(): bool
    {
        return false;
    }

    /**
     * Get the text of each part of a value that is a list
     *
     * @param list<string> $values
     * @return list<string>
     */
    public function items(array $values): array
    {
        return parent::items($this->read($values));
    }

    /**
     * Get what to fill in so that a row has an earlier value again, without the roles that are gone
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return list<string>
     */
    public function revive(string|array $value, Model $record): array
    {
        return array_values(array_intersect((array) $value, array_map(strval(...), array_keys(app(Roles::class)->all()))));
    }
}
