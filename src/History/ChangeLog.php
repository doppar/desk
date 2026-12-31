<?php

namespace Doppar\Desk\History;

use Doppar\Desk\Resource;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Table;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;

class ChangeLog
{
    private const PRUNED = 500;

    private const CHANCE = 100;

    private bool $ready = false;

    /**
     * Determine if the panel keeps a history
     *
     * @return bool
     */
    public function isOn(): bool
    {
        return (bool) config('desk.history.enabled', true);
    }

    /**
     * Determine if the panel keeps a history and its table is there
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->isOn() && ($this->ready = $this->ready || Table::exists(new Change()));
    }

    /**
     * Write down what happened to a row
     *
     * @param Resource $resource
     * @param Model $record
     * @param string $event
     * @param array<string, array<string, mixed>> $changes
     * @param string $action
     * @param Access $access
     * @return void
     */
    public function add(Resource $resource, Model $record, string $event, array $changes, string $action, Access $access): void
    {
        (new Change())->newQuery()->insert([
            'resource' => $resource->slug(),
            'record_key' => (string) $record->getKey(),
            'title' => $this->shorten(Words::untranslated(static fn(): string => $resource->titleOf($record))),
            'event' => $event,
            'action' => mb_substr($action, 0, 100),
            'changes' => $changes === [] ? null : Json::encode($changes),
            'user_id' => $access->userId(),
            'user_name' => $this->shorten($access->userName()),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if (random_int(1, self::CHANCE) === 1) {
            $this->prune($resource);
        }
    }

    /**
     * Get the changes of a row, the newest first
     *
     * @param Resource $resource
     * @param Model $record
     * @param int $limit
     * @param int|null $before
     * @return list<Change>
     */
    public function of(Resource $resource, Model $record, int $limit, ?int $before = null): array
    {
        $query = $this->about($resource, $record);

        if ($before !== null) {
            $query->where('id', '<', $before);
        }

        return array_values($query->orderBy('id', 'DESC')->limit($limit)->get()->all());
    }

    /**
     * Find a change of a row
     *
     * @param Resource $resource
     * @param Model $record
     * @param int $id
     * @return Change|null
     */
    public function find(Resource $resource, Model $record, int $id): ?Change
    {
        $change = $this->about($resource, $record)->where('id', $id)->first();

        return $change instanceof Change ? $change : null;
    }

    /**
     * Get the values that a row had before a change and everything after it
     *
     * @param Resource $resource
     * @param Model $record
     * @param Change $change
     * @return array<string, string|list<string>>
     */
    public function valuesBefore(Resource $resource, Model $record, Change $change): array
    {
        $values = [];

        $this->about($resource, $record)->where('id', '>=', (int) $change->id)->orderBy('id')->cursor(static function (Change $later) use (&$values): void {
            $values += self::earlier($later);
        });

        return $values;
    }

    /**
     * Get the values that a change replaced
     *
     * @param Change $change
     * @return array<string, string|list<string>>
     */
    public static function earlier(Change $change): array
    {
        $values = [];

        foreach ($change->changes() as $name => $sides) {
            $value = $sides['from'] ?? null;

            if (is_string($value)) {
                $values[$name] = $value;
            } elseif (is_array($value)) {
                $values[$name] = array_values(array_filter($value, is_string(...)));
            }
        }

        return $values;
    }

    /**
     * Remove some changes that are older than the resource keeps them
     *
     * @param Resource $resource
     * @return int
     */
    public function prune(Resource $resource): int
    {
        $days = $resource->getHistory()->getDays();

        if ($days === 0) {
            return 0;
        }

        $old = (new Change())->newQuery()
            ->select('id')
            ->where('resource', $resource->slug())
            ->where('created_at', '<', date('Y-m-d H:i:s', (int) strtotime("-{$days} days")))
            ->orderBy('created_at')
            ->limit(self::PRUNED)
            ->get()
            ->all();
        $keys = array_map(static fn(Change $change): int => (int) $change->id, array_values($old));

        if ($keys !== []) {
            (new Change())->newQuery()->whereIn('id', $keys)->delete();
        }

        return count($keys);
    }

    /**
     * Get the changes of a row
     *
     * @param Resource $resource
     * @param Model $record
     * @return Builder
     */
    private function about(Resource $resource, Model $record): Builder
    {
        return (new Change())->newQuery()->where('resource', $resource->slug())->where('record_key', (string) $record->getKey());
    }

    /**
     * Fit text into its column
     *
     * @param string $text
     * @return string
     */
    private function shorten(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', mb_scrub($text, 'UTF-8'))), 0, 255);
    }
}
