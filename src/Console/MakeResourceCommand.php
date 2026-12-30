<?php

namespace Doppar\Desk\Console;

use Phaseolies\Console\Schedule\Command;
use Phaseolies\Database\Database;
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
            $columns = array_values((new Database($model->getConnectionName()))->getTableColumns($model->getTable()));
            file_put_contents($file, (new ResourceWriter())->write($model, $columns));

            $this->displaySuccess('Resource created successfully');
            $this->line('<fg=yellow>File:</> <fg=white>' . $this->relativePath($file) . '</>');

            return Command::SUCCESS;
        });
    }
}
