<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Meaning\Meaning;
use Doppar\Desk\Meaning\Subject;
use Phaseolies\Console\Schedule\Command;
use Phaseolies\Database\Entity\Model;

class LearnCommand extends Command
{
    private const CHUNK = 100;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'desk:learn {resources?*}';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Learn what the rows of Desk mean, so that people can search by meaning';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $meaning = app(Meaning::class);
            $subjects = $this->subjects($meaning);
            $asked = array_values(array_filter((array) $this->argument('resources'), is_string(...)));
            $unknown = array_diff($asked, array_keys($subjects));
            $problem = match (true) {
                $unknown !== [] => 'There is no resource with searchByMeaning() called "' . implode('", "', $unknown) . '".',
                $subjects === [] => 'No grid has searchByMeaning() yet.',
                !$meaning->isInstalled() => 'Searching by meaning needs another package. Run "composer require doppar/embeds".',
                $meaning->missingTable() !== null => 'The table "' . $meaning->missingTable() . '" is missing. Run "php pool migrate".',
                default => null,
            };

            if ($problem !== null) {
                $this->displayError($problem);

                return Command::FAILURE;
            }

            foreach ($asked === [] ? $subjects : array_intersect_key($subjects, array_flip($asked)) as $slug => $subject) {
                [$learned, $total] = $this->learn($meaning, $subject);
                $this->line("<fg=white>{$slug}</> {$learned} of {$total} rows were new or changed.");
            }

            $gone = $meaning->clean(array_values($subjects));

            if ($gone > 0) {
                $this->line("{$gone} " . ($gone === 1 ? 'row was' : 'rows were') . ' forgotten.');
            }

            $this->displaySuccess('People can search by meaning.');

            return Command::SUCCESS;
        });
    }

    /**
     * Get what there is to learn, by the resource
     *
     * @param Meaning $meaning
     * @return array<string, Subject>
     */
    private function subjects(Meaning $meaning): array
    {
        $subjects = [];

        foreach (app(DeskManager::class)->all() as $slug => $resource) {
            $subject = $meaning->subjectOf($resource, $resource->getGrid());

            if ($subject !== null) {
                $subjects[$slug] = $subject;
            }
        }

        return $subjects;
    }

    /**
     * Learn every row of a subject, a part at a time
     *
     * @param Meaning $meaning
     * @param Subject $subject
     * @return array{0: int, 1: int}
     */
    private function learn(Meaning $meaning, Subject $subject): array
    {
        $name = (new $subject->entity())->getKeyName();
        $learned = 0;
        $total = 0;
        $last = null;
        $bar = $this->output->isDecorated() ? $this->createProgressBar($meaning->rows($subject)->withoutEagerLoad()->count()) : null;

        do {
            $query = $meaning->rows($subject)->orderBy($name)->limit(self::CHUNK);
            $records = array_values(($last === null ? $query : $query->where($name, '>', $last))->get()->all());
            $learned += $meaning->learnRecords($subject, $records);
            $total += count($records);
            $bar?->advance(count($records));
            $record = end($records);
            $last = $record instanceof Model ? $record->getKey() : null;
        } while (count($records) === self::CHUNK);

        $bar?->clear();

        return [$learned, $total];
    }
}
