<?php

namespace Doppar\Desk\Meaning;

use Phaseolies\Database\Entity\Query\Builder;
use Phaseolies\Support\Facades\DB;
use Phaseolies\Support\Facades\Schema;

final class Ledger
{
    public const TABLE = 'desk_meanings';

    private const CHUNK = 500;

    private ?bool $ready = null;

    /**
     * Determine if the table is there
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->ready ??= Schema::hasTable(self::TABLE);
    }

    /**
     * Determine if a row of the subject was learned
     *
     * @param Subject $subject
     * @return bool
     */
    public function knows(Subject $subject): bool
    {
        return $this->of($subject)->where('stamp', '!=', '')->limit(1)->get()->all() !== [];
    }

    /**
     * Get what was learned of these rows, as a stamp by the key of the row
     *
     * @param Subject $subject
     * @param list<int|string> $keys
     * @return array<int|string, string>
     */
    public function stamps(Subject $subject, array $keys): array
    {
        $stamps = [];

        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            foreach ($this->of($subject)->whereIn('record_key', array_map(strval(...), $chunk))->get() as $row) {
                $row = (array) $row;
                $stamps[(string) $row['record_key']] = (string) $row['stamp'];
            }
        }

        return $stamps;
    }

    /**
     * Keep the stamps of rows, where an empty one means that the row waits to be learned
     *
     * @param Subject $subject
     * @param array<int|string, string> $stamps
     * @return void
     */
    public function put(Subject $subject, array $stamps): void
    {
        foreach (array_chunk($stamps, self::CHUNK, true) as $chunk) {
            $rows = [];

            foreach ($chunk as $key => $stamp) {
                $rows[] = ['entity' => $subject->entity, 'topic' => $subject->topic, 'record_key' => (string) $key, 'stamp' => $stamp];
            }

            DB::bucket(self::TABLE)->upsert($rows, ['entity', 'topic', 'record_key'], ['stamp']);
        }
    }

    /**
     * Get the rows that wait to be learned
     *
     * @param Subject $subject
     * @param int $limit
     * @return list<string>
     */
    public function waiting(Subject $subject, int $limit): array
    {
        $keys = [];

        foreach ($limit < 1 ? [] : $this->of($subject)->where('stamp', '')->orderBy('id')->limit($limit)->get() as $row) {
            $keys[] = (string) ((array) $row)['record_key'];
        }

        return $keys;
    }

    /**
     * Get the rows that were learned, a part at a time after the last one
     *
     * @param Subject $subject
     * @param int $after
     * @return array<int, string>
     */
    public function learned(Subject $subject, int $after): array
    {
        $keys = [];

        foreach ($this->of($subject)->where('id', '>', $after)->orderBy('id')->limit(self::CHUNK)->get() as $row) {
            $row = (array) $row;
            $keys[(int) $row['id']] = (string) $row['record_key'];
        }

        return $keys;
    }

    /**
     * Forget rows
     *
     * @param Subject $subject
     * @param list<int|string> $keys
     * @return void
     */
    public function forget(Subject $subject, array $keys): void
    {
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $this->of($subject)->whereIn('record_key', array_map(strval(...), $chunk))->delete();
        }
    }

    /**
     * Get the topics of an entity
     *
     * @param string $entity
     * @return list<string>
     */
    public function topics(string $entity): array
    {
        $topics = [];

        foreach (DB::bucket(self::TABLE)->select('topic')->where('entity', $entity)->groupBy('topic')->get() as $row) {
            $topics[] = (string) ((array) $row)['topic'];
        }

        return $topics;
    }

    /**
     * Get a query for the rows of a subject
     *
     * @param Subject $subject
     * @return Builder
     */
    private function of(Subject $subject): Builder
    {
        return DB::bucket(self::TABLE)->where('entity', $subject->entity)->where('topic', $subject->topic);
    }
}
