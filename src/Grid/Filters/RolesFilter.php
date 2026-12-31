<?php

namespace Doppar\Desk\Grid\Filters;

use Doppar\Desk\Query\Nodes\Condition;
use Doppar\Desk\Roles\Assignment;
use Doppar\Desk\Teams\TeamAssignment;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Entity\Builder;

class RolesFilter extends SelectFilter
{
    private bool $isOfTeam = false;

    /**
     * Look at the roles that count only in the company that is open
     *
     * @param bool $isOfTeam
     * @return static
     */
    public function ofTeam(bool $isOfTeam = true): static
    {
        $this->isOfTeam = $isOfTeam;

        return $this;
    }

    /**
     * Add the condition to a query
     *
     * @param Builder $query
     * @param Condition $condition
     * @param bool $negated
     * @return void
     */
    public function apply(Builder $query, Condition $condition, bool $negated = false): void
    {
        if ($this->using !== null) {
            parent::apply($query, $condition, $negated);

            return;
        }

        if ($this->isPresence($condition)) {
            $this->keep($query, null, $condition->isKeyword('any') !== $negated);

            return;
        }

        $this->keep($query, array_map(intval(...), $this->storedValues($condition)), !$negated);
    }

    /**
     * Count nothing, because the roles are in a table without the other filters
     *
     * @param Builder $rows
     * @param string $search
     * @param bool $counted
     * @return list<array{value: string, label: string, count: int|null, color: string|null, icon: string|null}>
     */
    public function choices(Builder $rows, string $search = '', bool $counted = true): array
    {
        return parent::choices($rows, $search, false);
    }

    /**
     * Keep the people who have one of the roles, or those who have none of them
     *
     * @param Builder $query
     * @param list<int>|null $roles
     * @param bool $present
     * @return void
     */
    private function keep(Builder $query, ?array $roles, bool $present): void
    {
        $model = $query->getModel();
        $quote = $query->quoteIdentifier(...);
        $key = "{$quote($model->getTable())}.{$quote($model->getKeyName())}";
        $key = $query->getDriver() === 'pgsql' ? "CAST({$key} AS TEXT)" : $key;
        $table = $quote(($this->isOfTeam ? new TeamAssignment() : new Assignment())->getTable());
        $where = match (true) {
            $roles === null => ' WHERE 1 = 1',
            $roles === [] => ' WHERE 1 = 0',
            default => " WHERE {$quote('role_id')} IN (" . implode(', ', array_fill(0, count($roles), '?')) . ')',
        };
        $where .= $this->isOfTeam ? " AND {$quote('team_id')} = ?" : '';

        $query->whereRaw($key . ($present ? ' IN ' : ' NOT IN ') . "(SELECT {$quote('user_id')} FROM {$table}{$where})", [...$roles ?? [], ...($this->isOfTeam ? [app(Teams::class)->key()] : [])]);
    }
}
