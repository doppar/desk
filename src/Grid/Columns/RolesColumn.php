<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\RolesFilter;
use Doppar\Desk\Roles\Role;
use Doppar\Desk\Roles\Roles;
use Phaseolies\Database\Entity\Model;

class RolesColumn extends TagsColumn
{
    private bool $isOfTeam = false;

    /**
     * Show the roles that count only in the company that is open
     *
     * @return static
     */
    public function ofTeam(): static
    {
        $this->isOfTeam = true;

        return $this;
    }

    /**
     * Get the names of the roles of a user
     *
     * @param Model $record
     * @return mixed
     */
    public function value(Model $record): mixed
    {
        return $this->using !== null
            ? parent::value($record)
            : array_values(array_map(static fn(Role $role): string => (string) $role->name, $this->isOfTeam ? app(Roles::class)->here($record) : app(Roles::class)->everywhere($record)));
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return RolesFilter::make($this->name)->ofTeam($this->isOfTeam)->options(array_map(
            static fn(Role $role): string => (string) $role->name,
            app(Roles::class)->all()
        ));
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return 'shield';
    }
}
