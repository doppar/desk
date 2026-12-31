<?php

namespace Doppar\Desk\Meaning;

use Phaseolies\Support\Facades\Schema;

class Engine
{
    private const MANAGER = 'Doppar\\Embeds\\EmbedsManager';

    private const PIPELINE = 'Doppar\\AI\\Pipeline';

    private const TASK = 'Doppar\\AI\\Enum\\TaskEnum';

    private const VECTOR = 'Doppar\\Embeds\\Vector';

    /**
     * Determine if the package that finds rows by meaning is there
     *
     * @return bool
     */
    public function isInstalled(): bool
    {
        return class_exists(self::MANAGER) && class_exists(self::PIPELINE);
    }

    /**
     * Get the table that the storage needs and that is not there
     *
     * @return string|null
     */
    public function missingTable(): ?string
    {
        $isHere = config('embeds.driver', 'brute_force') !== 'brute_force' || Schema::hasTable('embeddings');

        return $isHere ? null : 'embeddings';
    }

    /**
     * Get what changes the numbers of a text, so that texts are learned again when it does
     *
     * @return string
     */
    public function version(): string
    {
        return $this->model() . '|' . (string) config('embeds.driver', 'brute_force');
    }

    /**
     * Turn a text into numbers that say what it means
     *
     * @param string $text
     * @return list<float>
     */
    public function embed(string $text): array
    {
        if (PHP_SAPI !== 'cli' && in_array(strtolower((string) ini_get('ffi.enable')), ['', '0', 'off', 'preload'], true)) {
            throw new \RuntimeException('Searching by meaning needs "ffi.enable=1" in the php.ini of the web server.');
        }

        $pipeline = self::PIPELINE;
        $vector = self::VECTOR;

        return $vector::flatten($pipeline::execute(task: constant(self::TASK . '::EMBEDDING'), data: $text, model: $this->model() ?: null));
    }

    /**
     * Keep the numbers of a row
     *
     * @param Subject $subject
     * @param int|string $key
     * @param list<float> $vector
     * @return void
     */
    public function keep(Subject $subject, int|string $key, array $vector): void
    {
        $this->driver()->index($subject->entity, $subject->topic, $key, $vector);
    }

    /**
     * Forget the numbers of a row
     *
     * @param Subject $subject
     * @param int|string $key
     * @return void
     */
    public function forget(Subject $subject, int|string $key): void
    {
        $this->driver()->forget($subject->entity, $subject->topic, $key);
    }

    /**
     * Get the closest rows with how close each one is, the closest first
     *
     * @param Subject $subject
     * @param list<float> $vector
     * @param int $limit
     * @return array<int|string, float>
     */
    public function nearest(Subject $subject, array $vector, int $limit): array
    {
        $nearest = [$this->driver(), 'nearest'];

        if (!is_callable($nearest)) {
            throw new \RuntimeException('Searching by meaning needs a newer doppar/embeds. Run "composer update doppar/embeds".');
        }

        return $nearest($subject->entity, $subject->topic, $vector, $limit);
    }

    /**
     * Get the storage in the settings of the package
     *
     * @return mixed
     */
    private function driver(): mixed
    {
        $manager = self::MANAGER;

        return $manager::driver();
    }

    /**
     * Get the name of the model, or nothing for the usual one
     *
     * @return string
     */
    private function model(): string
    {
        $model = config('desk.meaning.model');

        return is_string($model) ? $model : '';
    }
}
