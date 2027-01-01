<?php

namespace Doppar\Desk\Support;

use Closure;
use Doppar\Desk\Deleted\DeletedResource;
use Doppar\Desk\Form\Fields\TakesFiles;
use Doppar\Desk\Grid\Actions\Action;
use Doppar\Desk\History\Recorder;
use Doppar\Desk\Resource;
use Doppar\Desk\Roles\Roles;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Log;

trait ChangesRecords
{
    private ?Recorder $recorder = null;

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
     * Change a row completely or not at all, and keep the change in the history of the resource
     *
     * @param Resource|null $resource
     * @param Model $record
     * @param Closure(): mixed $change
     * @param string $action
     * @return mixed
     */
    protected function follow(?Resource $resource, Model $record, Closure $change, string $action = ''): mixed
    {
        if ($resource === null) {
            return $this->atomically($record, $change);
        }

        $recorder = $this->recorder ??= app(Recorder::class);

        return $this->atomically($record, static fn(): mixed => $recorder->follow($resource, $record, $change, $action));
    }

    /**
     * Run an action on a row, and remove the files of the row when it is gone afterwards
     *
     * @param Resource $resource
     * @param Action $action
     * @param Model $record
     * @return void
     */
    protected function perform(Resource $resource, Action $action, Model $record): void
    {
        $roles = app(Roles::class);
        $wasAdministrator = $roles->isAdministrator($record);

        $this->follow($resource, $record, static function () use ($action, $record, $roles, $wasAdministrator): void {
            $action->run($record);

            if ($wasAdministrator) {
                $roles->keepAdministrator();
            }
        }, Words::untranslated($action->getLabel(...)));

        $source = $resource instanceof DeletedResource ? $resource->source() : $resource;
        $fields = array_filter($source->getForm()->getFields(), static fn(object $field): bool => $field instanceof TakesFiles);

        if ($fields === [] || $record->newQuery()->withoutSoftDeleteScope()->where($record->getKeyName(), $record->getKey())->exists()) {
            return;
        }

        foreach ($fields as $field) {
            $field->discard($record);
        }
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

        return Words::of('The database refused the change.');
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
     * Get the actions that the current user may run on selected rows
     *
     * @param Access $access
     * @param Resource $resource
     * @param array<string, Action> $actions
     * @return array<string, Action>
     */
    protected function selectionActionsFor(Access $access, Resource $resource, array $actions): array
    {
        return array_filter(
            $actions,
            static fn(Action $action): bool => $action->isOnSelection() && $access->allows($resource, $action->getAbility())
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

    /**
     * Get the keys of the rows that an action deleted and that the current user may restore
     *
     * @param DeletedResource|null $deleted
     * @param Access $access
     * @param list<Model> $records
     * @return list<string>
     */
    protected function restorable(?DeletedResource $deleted, Access $access, array $records): array
    {
        $kept = $deleted === null ? [] : array_filter(
            $records,
            static fn(Model $record): bool => $record->trashed() && $access->allows($deleted, 'restore', $record)
        );

        return array_values(array_map(static fn(Model $record): string => (string) $record->getKey(), $kept));
    }
}
