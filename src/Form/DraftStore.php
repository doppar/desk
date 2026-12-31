<?php

namespace Doppar\Desk\Form;

use DateTimeImmutable;
use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Query\Builder;
use Phaseolies\Support\Facades\Schema;

class DraftStore
{
    private const TABLE = 'desk_drafts';

    private const LIFETIME = 30 * 86400;

    /**
     * Get what somebody started, or null while the migration has not run
     *
     * @param string $userId
     * @param string $form
     * @return Draft|null
     */
    public function find(string $userId, string $form): ?Draft
    {
        $row = $this->read($userId, $form);

        if (!is_array($row)) {
            return $row === null ? new Draft() : null;
        }

        $savedAt = new DateTimeImmutable((string) $row['updated_at']);

        if ($savedAt->getTimestamp() < time() - self::LIFETIME) {
            return new Draft();
        }

        $values = json_decode((string) $row['content'], true);

        return new Draft(is_array($values) ? $values : [], (string) $row['step'], $savedAt);
    }

    /**
     * Keep what somebody filled in so far
     *
     * @param string $userId
     * @param string $form
     * @param Draft $draft
     * @return void
     */
    public function save(string $userId, string $form, Draft $draft): void
    {
        $content = json_encode($draft->values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $row = ['content' => $content, 'step' => mb_substr($draft->step, 0, 20), 'updated_at' => date('Y-m-d H:i:s')];

        if ($this->owned($userId, $form)->exists()) {
            $this->owned($userId, $form)->update($row);
        } else {
            try {
                $this->query()->insert(['user_id' => $userId, 'form' => self::name($form)] + $row);
            } catch (\PDOException) {
                $this->owned($userId, $form)->update($row);
            }
        }

        Uploads::hold($content, self::LIFETIME);
        $this->sweep();
    }

    /**
     * Forget what somebody started
     *
     * @param string $userId
     * @param string $form
     * @return void
     */
    public function delete(string $userId, string $form): void
    {
        $row = $this->read($userId, $form);

        if (is_array($row)) {
            Uploads::hold((string) $row['content'], 0);
            $this->owned($userId, $form)->delete();
        }
    }

    /**
     * Read the row of a draft, which is null when there is none and false while the migration has not run
     *
     * @param string $userId
     * @param string $form
     * @return array<string, mixed>|false|null
     */
    private function read(string $userId, string $form): array|false|null
    {
        try {
            $row = $this->owned($userId, $form)->first();
        } catch (\PDOException $exception) {
            return Schema::hasTable(self::TABLE) ? throw $exception : false;
        }

        return $row?->all();
    }

    /**
     * Now and then remove what nobody went on with
     *
     * @return void
     */
    private function sweep(): void
    {
        if (random_int(1, 50) === 1) {
            $this->query()->where('updated_at', '<', date('Y-m-d H:i:s', time() - self::LIFETIME))->delete();
        }
    }

    /**
     * Get a query for the draft of one person
     *
     * @param string $userId
     * @param string $form
     * @return Builder
     */
    private function owned(string $userId, string $form): Builder
    {
        return $this->query()->where('user_id', $userId)->where('form', self::name($form));
    }

    /**
     * Get the name that a draft is kept under, which fits in the table
     *
     * @param string $form
     * @return string
     */
    private static function name(string $form): string
    {
        $form = app(Teams::class)->scoped($form);

        return strlen($form) > 180 ? hash('sha256', $form) : $form;
    }

    /**
     * Get a query for the table
     *
     * @return Builder
     */
    private function query(): Builder
    {
        return (new Database())->bucket(self::TABLE);
    }
}
