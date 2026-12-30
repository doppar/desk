<?php

namespace Doppar\Desk\Support;

use Closure;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\Resource;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Log;

trait ChangesRecords
{
    /**
     * Change a row completely or not at all
     *
     * @param Model $record
     * @param Closure(): mixed $change
     * @return mixed
     */
    protected function atomically(Model $record, Closure $change): mixed
    {
        return (new Database($record->getConnectionName()))->transaction($change);
    }

    /**
     * Get a message for people about an error, without the details of the database
     *
     * @param \RuntimeException $exception
     * @return string
     */
    protected function refusal(\RuntimeException $exception): string
    {
        if (!$exception instanceof \PDOException && !$exception->getPrevious() instanceof \PDOException) {
            return $exception->getMessage();
        }

        Log::error($exception->getMessage());

        return 'The database refused the change.';
    }

    /**
     * Get the actions people can run on a row
     *
     * @param Access $access
     * @param Resource $resource
     * @param array<string, Action> $actions
     * @param Model $record
     * @return array<string, Action>
     */
    protected function actionsFor(Access $access, Resource $resource, array $actions, Model $record): array
    {
        return array_filter(
            $actions,
            fn(Action $action): bool => $action->isOnRows() && $this->mayRun($access, $resource, $action, $record)
        );
    }

    /**
     * Determine if an action can run on a row
     *
     * @param Access $access
     * @param Resource $resource
     * @param Action $action
     * @param Model $record
     * @return bool
     */
    protected function mayRun(Access $access, Resource $resource, Action $action, Model $record): bool
    {
        return $action->isVisibleFor($record) && $access->allows($resource, $action->getAbility(), $record);
    }
}
