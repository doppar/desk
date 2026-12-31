<?php

namespace Doppar\Desk\Generator;

use Phaseolies\Database\Entity\Model;

final class Models
{
    /**
     * @param string $path
     * @param string $namespace
     */
    public function __construct(private readonly string $path, private readonly string $namespace = 'App\\Models') {}

    /**
     * Get the class that every file of the folder should hold
     *
     * @return list<string>
     */
    public function classes(): array
    {
        if (!is_dir($this->path)) {
            return [];
        }

        $classes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $name = substr($file->getPathname(), strlen(rtrim($this->path, '/\\')) + 1, -4);
                $classes[] = $this->namespace . '\\' . str_replace('/', '\\', $name);
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * Get the entity of each table that has one
     *
     * @param list<string> $tables
     * @param string|null $connection
     * @param string $default
     * @return array<string, class-string<Model>>
     */
    public function byTable(array $tables, ?string $connection, string $default): array
    {
        $names = array_combine(array_map(strtolower(...), $tables), $tables);
        $found = [];

        foreach ($this->classes() as $class) {
            if (!is_subclass_of($class, Model::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $model = new $class();
            $table = $names[$model->getTable()] ?? null;

            if ($table !== null && ($model->getConnectionName() ?? $default) === ($connection ?? $default)) {
                $found[$table] ??= $class;
            }
        }

        return $found;
    }
}
