<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\DeskManager;
use Doppar\Desk\Generator\Planner;
use Doppar\Desk\Generator\ResourceWriter;
use Doppar\Desk\Generator\SchemaReader;
use Doppar\Desk\Resource;
use PDO;
use Phaseolies\Console\Schedule\Command;
use Phaseolies\Database\Entity\Model;

class MakeResourceCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $name = 'make:desk {entity}';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Create a Desk resource from an entity';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $argument = $this->argument('entity');
            $entity = str_replace('/', '\\', trim(is_string($argument) ? $argument : '', '/\\'));
            $class = class_exists($entity) ? $entity : 'App\\Models\\' . $entity;

            if (!is_subclass_of($class, Model::class)) {
                $this->displayError("There is no entity [{$class}].");

                return Command::FAILURE;
            }

            $name = class_basename($class) . 'Resource';
            $file = $this->generatedFilePath('src/Desk', $name);

            if (file_exists($file)) {
                $this->displayError('Resource already exists at:');
                $this->line('<fg=white>' . $this->relativePath($file) . '</>');

                return Command::FAILURE;
            }

            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            $model = new $class();
            $pdo = $model->getConnection();
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $resources = array_map(static fn(Resource $resource): string => $resource->entity(), array_values(app(DeskManager::class)->all()));
            $planner = new Planner((new SchemaReader($pdo))->tables(), driver: $driver);
            file_put_contents($file, (new ResourceWriter())->write($planner->existing($model), [...$resources, $class]));

            $this->displaySuccess('Resource created successfully');
            $this->line('<fg=yellow>File:</> <fg=white>' . $this->relativePath($file) . '</>');

            return Command::SUCCESS;
        });
    }
}
