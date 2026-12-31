<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Generator\Entity;
use Doppar\Desk\Generator\EntityWriter;
use Doppar\Desk\Generator\Models;
use Doppar\Desk\Generator\Planner;
use Doppar\Desk\Generator\ResourceWriter;
use Doppar\Desk\Generator\SchemaReader;
use Doppar\Desk\Generator\Table;
use Doppar\Desk\Resource;
use Doppar\Desk\Teams\Teams;
use PDO;
use Phaseolies\Console\Schedule\Command;
use Phaseolies\Database\Database;

class GenerateCommand extends Command
{
    private const EVERYTHING = 'All of them';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'desk:generate {tables?*} {--all} {--connection=}';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Create the models and Desk resources of the tables in your database';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $default = (string) config('database.default');
            $connection = $this->option('connection');
            $connection = is_string($connection) && !in_array($connection, ['', $default], true) ? $connection : null;

            if (!is_array(config('database.connections.' . ($connection ?? $default)))) {
                $this->displayError('There is no connection [' . ($connection ?? $default) . '] in config/database.php.');

                return Command::FAILURE;
            }

            $pdo = Database::getPdoInstance($connection);
            $tables = (new SchemaReader($pdo))->tables();
            $models = new Models(base_path('src/Models'));
            $existing = $models->byTable(array_map(strval(...), array_keys($tables)), $connection, $default);
            $planner = new Planner($tables, $existing, (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME), $connection, 'App\\Models', $models->classes());
            $desk = app(DeskManager::class);
            $own = array_map(static fn(Resource $resource): string => $resource->entity(), array_filter($desk->all(), static fn(Resource $resource): bool => !str_starts_with($resource::class, 'Doppar\\Desk\\')));
            $chosen = $this->tables($tables, $planner, array_intersect($existing, $own), array_intersect($existing, array_map(static fn(Resource $resource): string => $resource->entity(), $desk->all())));

            if ($chosen === null) {
                return Command::FAILURE;
            }

            if ($chosen === []) {
                $this->displayInfo('There is nothing to create. Every table that can have a resource has one.');

                return Command::SUCCESS;
            }

            return $this->create($planner->plan($chosen), $desk);
        });
    }

    /**
     * Get the tables to use, or null when something is wrong with them
     *
     * @param array<string, Table> $tables
     * @param Planner $planner
     * @param array<string, string> $finished
     * @param array<string, string> $covered
     * @return list<string>|null
     */
    private function tables(array $tables, Planner $planner, array $finished, array $covered): ?array
    {
        $asked = array_values(array_unique(array_filter((array) $this->argument('tables'), is_string(...))));

        foreach ($asked as $name) {
            $problem = isset($finished[$name]) ? 'it has a resource already' : $planner->problem($name);

            if ($problem !== null) {
                $this->displayError("The table [{$name}] cannot be used, because {$problem}.");

                return null;
            }
        }

        if ($asked !== []) {
            return $asked;
        }

        $names = array_map(strval(...), array_keys($tables));
        $open = array_values(array_filter($names, static fn(string $name): bool => !isset($covered[$name]) && !Planner::isPrivate($name)));
        $usable = array_values(array_filter($open, static fn(string $name): bool => $planner->problem($name) === null));

        foreach (array_diff($open, $usable) as $name) {
            $this->line("<fg=gray>{$name} is left out, because {$planner->problem($name)}.</>");
        }

        if ($usable === [] || $this->option('all')) {
            return $usable;
        }

        if (!$this->isInteractive()) {
            $this->displayError('Name the tables, or add --all to use every table.');

            return null;
        }

        $picked = $this->multipleChoice('Which tables do you want in the panel? Write their numbers with a comma between them.', [self::EVERYTHING, ...$usable]);

        return in_array(self::EVERYTHING, $picked, true) ? $usable : array_values($picked);
    }

    /**
     * Show what will be created and write it after a yes
     *
     * @param list<Entity> $entities
     * @param DeskManager $desk
     * @return int
     */
    private function create(array $entities, DeskManager $desk): int
    {
        $resources = $desk->all();
        $files = $rows = $listed = [];

        foreach ($entities as $entity) {
            $file = $this->generatedFilePath('src/Desk', $entity->name() . 'Resource');
            $isListed = $entity->isListed && !file_exists($file);

            if ($entity->isListed && !$isListed) {
                $this->displayWarning($this->relativePath($file) . " exists already, so the table [{$entity->table->name}] gets no resource.");
            }

            if ($isListed) {
                $listed[$file] = $entity;
            }

            if ($entity->isNew) {
                $files[$this->generatedFilePath('src/Models', $entity->name())] = (new EntityWriter())->write($entity);
            }

            if ($entity->isNew || $isListed) {
                $rows[] = [
                    $entity->table->name,
                    $entity->isNew ? "src/Models/{$entity->name()}.php" : '<fg=gray>exists already</>',
                    $isListed ? $this->relativePath($file) : '<fg=gray>none</>',
                ];
            }
        }

        $covered = array_values(array_unique([
            ...array_map(static fn(Resource $resource): string => $resource->entity(), array_values($resources)),
            ...array_map(static fn(Entity $entity): string => $entity->class, array_values($listed)),
        ]));

        foreach ($listed as $file => $entity) {
            $taken = array_keys(array_filter($resources, static fn(Resource $resource): bool => $resource->entity() !== $entity->class));
            $files[$file] = (new ResourceWriter())->write($entity, $covered, array_map(strval(...), $taken));
        }

        if ($files === []) {
            return Command::FAILURE;
        }

        $this->createTable()->setHeaders(['Table', 'Model', 'Resource'])->setRows($rows)->render();

        if (!$this->confirm('Create these files?')) {
            $this->displayInfo('Nothing was created.');

            return Command::SUCCESS;
        }

        foreach ($files as $file => $code) {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            if (file_put_contents($file, $code) === false) {
                $this->displayError('This file could not be written: ' . $this->relativePath($file));

                return Command::FAILURE;
            }
        }

        $this->displaySuccess(count($files) === 1 ? 'Created 1 file' : 'Created ' . count($files) . ' files');
        $this->hints(array_values($listed));
        $this->line('Open <fg=yellow>' . $desk->url() . '</> to see your data.');

        return Command::SUCCESS;
    }

    /**
     * Tell what the generated files leave to a person
     *
     * @param list<Entity> $entities
     * @return void
     */
    private function hints(array $entities): void
    {
        foreach ($entities as $entity) {
            foreach ($entity->isNew ? [] : $entity->table->references as $reference) {
                if ($entity->relationOf($reference->column) === null) {
                    $this->line("<fg=gray>{$entity->name()} has no relation for {$reference->column}, so the panel shows only the key.</>");
                }
            }
        }

        if (app(Teams::class)->isOn()) {
            $this->line('<fg=yellow>This panel has several companies.</> A resource without a path to a company needs $team or $shared before it opens.');
        }
    }
}
