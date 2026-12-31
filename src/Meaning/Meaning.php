<?php

namespace Doppar\Desk\Meaning;

use Doppar\Desk\Grid\Filters\MeaningFilter;
use Doppar\Desk\Grid\Grid;
use Doppar\Desk\Resource;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Boundary;
use Phaseolies\Application;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Log;

final class Meaning
{
    public const ROWS = 100;

    private const AT_ONCE = 25;

    private const FIRST_LOOK = 200;

    private const LAST_LOOK = 5000;

    private const SHARE_OF_BEST = 0.65;

    /**
     * @var array<string, Subject>
     */
    private array $subjects = [];

    /**
     * @var array<string, bool>
     */
    private array $known = [];

    /**
     * @var array<string, array<int|string, true>>
     */
    private array $changed = [];

    /**
     * @var array<string, list<int|string>>
     */
    private array $found = [];

    /**
     * @param Engine $engine
     * @param Ledger $ledger
     */
    public function __construct(
        private readonly Engine $engine,
        private readonly Ledger $ledger,
    ) {}

    /**
     * Determine if the package that finds rows by meaning is there
     *
     * @return bool
     */
    public function isInstalled(): bool
    {
        return $this->engine->isInstalled();
    }

    /**
     * Determine if rows can be learned
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->engine->isInstalled() && $this->ledger->isReady();
    }

    /**
     * Get the table that has to be made before rows can be learned
     *
     * @return string|null
     */
    public function missingTable(): ?string
    {
        return $this->ledger->isReady() ? $this->engine->missingTable() : Ledger::TABLE;
    }

    /**
     * Follow the rows of a resource and get the filter for them, once some were learned
     *
     * @param Resource $resource
     * @param Grid $grid
     * @return MeaningFilter|null
     */
    public function filterOf(Resource $resource, Grid $grid): ?MeaningFilter
    {
        $subject = $this->subjectOf($resource, $grid);

        if ($subject === null || !$this->isReady()) {
            return null;
        }

        $this->follow($subject);

        if (!($this->known[$subject->key()] ??= $this->ledger->knows($subject))) {
            return null;
        }

        $name = $grid->getMeaningName();

        return MeaningFilter::make($name)
            ->label($name === 'about' ? Words::of('About') : Text::headline($name))
            ->column($resource->newEntity()->getKeyName())
            ->finding(fn(string $text): array => $this->closest($resource, $subject, $text));
    }

    /**
     * Get what is learned of the rows of a resource
     *
     * @param Resource $resource
     * @param Grid $grid
     * @return Subject|null
     */
    public function subjectOf(Resource $resource, Grid $grid): ?Subject
    {
        return $grid->getMeaning() === [] ? null : new Subject($resource->newEntity()::class, $grid->getMeaning());
    }

    /**
     * Learn rows again when they change
     *
     * @param Subject $subject
     * @return void
     */
    private function follow(Subject $subject): void
    {
        if (isset($this->subjects[$subject->key()])) {
            return;
        }

        $this->subjects[$subject->key()] = $subject;
        HookHandler::register($subject->entity, ['after_created' => LearnRow::class, 'after_updated' => LearnRow::class, 'after_deleted' => LearnRow::class]);
    }

    /**
     * Remember that a row changed, and learn it when the answer is on its way
     *
     * @param Model $record
     * @return void
     */
    public function note(Model $record): void
    {
        $isFirst = $this->changed === [];

        foreach ($this->subjects as $name => $subject) {
            if ($subject->entity === $record::class && $record->getKey() !== null) {
                $this->changed[$name][$record->getKey()] = true;
            }
        }

        if (!$isFirst || $this->changed === []) {
            return;
        }

        $app = app();
        $app instanceof Application && $app->hasDeferScope() ? $app->defer($this->catchUp(...)) : $this->catchUp();
    }

    /**
     * Learn the rows that changed, and leave the rest of a large number for later
     *
     * @return void
     */
    public function catchUp(): void
    {
        $changed = $this->changed;
        $this->changed = [];

        foreach ($changed as $name => $keys) {
            $subject = $this->subjects[$name];
            $keys = array_keys($keys);
            $now = array_slice($keys, 0, self::AT_ONCE);

            try {
                $this->ledger->put($subject, array_fill_keys(array_slice($keys, self::AT_ONCE), ''));
                $this->learn($subject, [...$now, ...$this->ledger->waiting($subject, self::AT_ONCE - count($now))]);
            } catch (\Throwable $exception) {
                Log::error('Rows not learned: ' . $exception->getMessage());
                $this->ledger->put($subject, array_fill_keys($now, ''));
            }
        }
    }

    /**
     * Learn what these rows say, and forget those that are gone
     *
     * @param Subject $subject
     * @param list<int|string> $keys
     * @return int
     */
    public function learn(Subject $subject, array $keys): int
    {
        if ($keys === []) {
            return 0;
        }

        $records = [];

        foreach ($this->rows($subject)->whereIn((new $subject->entity())->getKeyName(), $keys)->get() as $record) {
            $records[] = $record;
        }

        $found = array_map(static fn(Model $record): string => (string) $record->getKey(), $records);
        $this->forget($subject, array_values(array_diff(array_map(strval(...), $keys), $found)));

        return $this->learnRecords($subject, $records);
    }

    /**
     * Learn what these rows say when it is new, and get how many were
     *
     * @param Subject $subject
     * @param list<Model> $records
     * @return int
     */
    public function learnRecords(Subject $subject, array $records): int
    {
        $known = $this->ledger->stamps($subject, array_map(static fn(Model $record): string => (string) $record->getKey(), $records));
        $version = $this->engine->version();
        $boundary = app(Boundary::class);
        $stamps = [];

        try {
            foreach ($records as $record) {
                $key = (string) $record->getKey();
                $text = $subject->textOf($record, static fn(Model $related): bool => $boundary->agree($record, $related));
                $stamp = hash('sha256', "{$version}|{$text}");

                if (($known[$key] ?? '') === $stamp) {
                    continue;
                }

                $text === '' ? $this->engine->forget($subject, $key) : $this->engine->keep($subject, $key, $this->engine->embed($text));
                $stamps[$key] = $stamp;
            }
        } finally {
            $this->ledger->put($subject, $stamps);
            $this->found = [];
            $this->known = [];
        }

        return count($stamps);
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
        foreach ($keys as $key) {
            $this->engine->forget($subject, $key);
        }

        $this->ledger->forget($subject, $keys);
        $this->found = [];
    }

    /**
     * Get a query for all rows of a subject, the deleted ones as well
     *
     * @param Subject $subject
     * @return Builder
     */
    public function rows(Subject $subject): Builder
    {
        $entity = new $subject->entity();
        $query = $entity->newQuery();

        if ($entity->usesSoftDeletes()) {
            $query->withTrashed();
        }

        foreach ($subject->relations() as $relation) {
            $query->embed($relation);
        }

        return $query;
    }

    /**
     * Forget the rows that are gone and what was learned for older settings, and get how many there were
     *
     * @param list<Subject> $subjects
     * @return int
     */
    public function clean(array $subjects): int
    {
        $gone = 0;
        $used = array_map(static fn(Subject $subject): string => $subject->key(), $subjects);

        foreach (array_unique(array_map(static fn(Subject $subject): string => $subject->entity, $subjects)) as $entity) {
            foreach ($this->ledger->topics($entity) as $topic) {
                $subject = new Subject($entity, [], $topic);
                $gone += $this->cleanOne($subject, !in_array($subject->key(), $used, true));
            }
        }

        return $gone;
    }

    /**
     * Forget the rows of one subject that are gone, or all of them
     *
     * @param Subject $subject
     * @param bool $all
     * @return int
     */
    private function cleanOne(Subject $subject, bool $all): int
    {
        $name = (new $subject->entity())->getKeyName();
        $after = 0;
        $count = 0;

        while (($keys = $this->ledger->learned($subject, $after)) !== []) {
            $after = (int) array_key_last($keys);
            $kept = [];

            foreach ($all ? [] : $this->rows($subject)->select($name)->whereIn($name, array_values($keys))->get() as $record) {
                $kept[] = (string) $record->getKey();
            }

            $gone = array_values(array_diff($keys, $kept));
            $this->forget($subject, $gone);
            $count += count($gone);
        }

        return $count;
    }

    /**
     * Find the rows whose meaning is close to a text, the closest first, among those that the resource shows
     *
     * @param Resource $resource
     * @param Subject $subject
     * @param string $text
     * @return list<int|string>
     */
    public function closest(Resource $resource, Subject $subject, string $text): array
    {
        $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 500);

        if ($text === '') {
            return [];
        }

        ['sql' => $sql, 'bindings' => $bindings] = $resource->records()->debug();
        $place = hash('sha256', serialize([$subject->key(), $text, $sql, array_map(strval(...), $bindings)]));

        return $this->found[$place] ??= $this->search($resource, $subject, $this->engine->embed($text));
    }

    /**
     * Look further and further until there are enough rows, or the next ones are too far away
     *
     * @param Resource $resource
     * @param Subject $subject
     * @param list<float> $vector
     * @return list<int|string>
     */
    private function search(Resource $resource, Subject $subject, array $vector): array
    {
        $least = (float) config('desk.meaning.closeness', 0.2);
        $name = $resource->newEntity()->getKeyName();
        $limit = self::FIRST_LOOK;

        while (true) {
            $scores = $this->engine->nearest($subject, $vector, $limit);
            $close = array_filter($scores, static fn(float $score): bool => $score >= $least);
            $shown = [];

            foreach ($close === [] ? [] : $resource->records()->withoutEagerLoad()->select($name)->whereIn($name, array_keys($close))->get() as $record) {
                $shown[(string) $record->getKey()] = $record->getKey();
            }

            $close = array_intersect_key($close, $shown);
            $best = $close === [] ? 0.0 : max($close);
            $close = array_filter($close, static fn(float $score): bool => $score >= $best * self::SHARE_OF_BEST);
            $farthest = $scores === [] ? 0.0 : min($scores);

            if (count($close) >= self::ROWS || count($scores) < $limit || $limit >= self::LAST_LOOK || $farthest < max($least, $best * self::SHARE_OF_BEST)) {
                return array_map(static fn(int|string $key): int|string => $shown[$key], array_slice(array_keys($close), 0, self::ROWS));
            }

            $limit *= 5;
        }
    }
}
