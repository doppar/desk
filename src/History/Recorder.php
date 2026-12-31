<?php

namespace Doppar\Desk\History;

use Closure;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Phaseolies\Database\Entity\Model;

final class Recorder
{
    private const NAMED = 50;

    /**
     * @var \WeakMap<Resource, Tracker>
     */
    private \WeakMap $trackers;

    /**
     * @param ChangeLog $log
     * @param Access $access
     */
    public function __construct(
        private readonly ChangeLog $log,
        private readonly Access $access,
    ) {
        $this->trackers = new \WeakMap();
    }

    /**
     * Change a row and write down what is different afterwards
     *
     * @param Resource $resource
     * @param Model $record
     * @param Closure(): mixed $change
     * @param string $action
     * @param array<string, array<string, mixed>> $links
     * @return mixed
     */
    public function follow(Resource $resource, Model $record, Closure $change, string $action = '', array $links = []): mixed
    {
        $resource = $resource->origin();

        if (!$resource->getHistory()->isEnabled() || !$this->log->isReady()) {
            return $change();
        }

        $tracker = $this->trackers[$resource] ??= new Tracker($resource);
        $isNew = $record->getKey() === null;
        $values = $isNew ? [] : $tracker->read($record);
        $secrets = $isNew ? [] : $tracker->secrets($record);
        $isTrashed = $record->trashed();
        $result = $change();
        $fresh = $this->fresh($record);

        if ($fresh === null) {
            if (!$isNew) {
                $this->log->add($resource, $record, $record->usesSoftDeletes() ? Change::ERASED : Change::DELETED, [], $action, $this->access);
            }

            return $result;
        }

        if ($isNew) {
            $this->log->add($resource, $fresh, Change::CREATED, [], $action, $this->access);

            return $result;
        }

        $changes = $this->compare($values, $tracker->read($fresh), $secrets, $tracker->secrets($fresh));
        $changes += array_diff_key($links, $values, array_flip($resource->getHistory()->getExcept()));
        $event = match (true) {
            $fresh->trashed() === $isTrashed => Change::UPDATED,
            $isTrashed => Change::RESTORED,
            default => Change::DELETED,
        };

        if ($changes !== [] || $event !== Change::UPDATED) {
            $this->log->add($resource, $fresh, $event, $changes, $action, $this->access);
        }

        return $result;
    }

    /**
     * Describe rows that are added to a relation or taken out of it
     *
     * @param string $label
     * @param list<string> $titles
     * @param bool $isAdded
     * @return array<string, mixed>
     */
    public static function link(string $label, array $titles, bool $isAdded): array
    {
        $more = count($titles) - self::NAMED;

        return ['label' => $label, $isAdded ? 'added' : 'removed' => array_slice($titles, 0, self::NAMED)] + ($more > 0 ? ['more' => $more] : []);
    }

    /**
     * Get what is different between two states of a row
     *
     * @param array<string, string|list<string>> $before
     * @param array<string, string|list<string>> $after
     * @param array<string, string> $secretBefore
     * @param array<string, string> $secretAfter
     * @return array<string, array<string, mixed>>
     */
    private function compare(array $before, array $after, array $secretBefore, array $secretAfter): array
    {
        $changes = [];

        foreach ($after as $name => $value) {
            if ($value !== $before[$name]) {
                $changes[$name] = ['from' => $before[$name], 'to' => $value];
            }
        }

        foreach ($secretAfter as $name => $value) {
            if ($value !== $secretBefore[$name]) {
                $changes[$name] = ['secret' => true];
            }
        }

        return $changes;
    }

    /**
     * Read a row again, whether or not it is deleted
     *
     * @param Model $record
     * @return Model|null
     */
    private function fresh(Model $record): ?Model
    {
        if ($record->getKey() === null) {
            return null;
        }

        $fresh = $record->newQuery()->withoutSoftDeleteScope()->where($record->getKeyName(), $record->getKey())->first();

        return $fresh instanceof Model ? $fresh : null;
    }
}
