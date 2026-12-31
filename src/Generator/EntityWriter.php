<?php

namespace Doppar\Desk\Generator;

final class EntityWriter
{
    /**
     * Write the class of an entity
     *
     * @param Entity $entity
     * @return string
     */
    public function write(Entity $entity): string
    {
        $namespace = substr($entity->class, 0, (int) strrpos($entity->class, '\\'));
        $imports = ['use Phaseolies\\Database\\Entity\\Model;'];
        $table = $entity->table;
        $parts = [];

        if ($entity->keepsDeleted()) {
            $imports[] = 'use Phaseolies\\Database\\Entity\\Attributes\\SoftDeletes;';
        }

        if ($entity->connection !== null) {
            $parts[] = $this->property('The connection of the entity', 'string', 'connection', var_export($entity->connection, true));
        }

        $parts[] = $this->property('The table of the entity', 'string', 'table', var_export($table->name, true));

        if ($table->keys[0] !== 'id') {
            $parts[] = $this->property('The primary key of the table', 'string', 'primaryKey', var_export($table->keys[0], true));
        }

        $parts[] = $this->property('The attributes that may be filled', 'array', 'creatable', $this->list($entity->creatable));
        $secrets = array_values(array_filter(array_map(strval(...), array_keys($table->columns)), Columns::isSecret(...)));

        if ($secrets !== []) {
            $parts[] = $this->property('The attributes that are never shown', 'array', 'unexposable', $this->list($secrets));
        }

        if (!$entity->hasTimes()) {
            $parts[] = $this->property('Determine if the entity keeps the times of a row', 'bool', 'timeStamps', 'false');
        }

        foreach ($entity->relations as $relation) {
            $type = ucfirst($relation->type);
            $imports[] = "use Phaseolies\\Database\\Entity\\Relations\\{$type};";
            $parts[] = $this->relation($relation, $namespace, $table->name);
        }

        $imports = array_unique($imports);
        sort($imports);

        return "<?php\n\nnamespace {$namespace};\n\n" . implode("\n", $imports) . "\n\n"
            . ($entity->keepsDeleted() ? "#[SoftDeletes]\n" : '')
            . "class {$entity->name()} extends Model\n{\n" . implode("\n\n", $parts) . "\n}\n";
    }

    /**
     * Write a property
     *
     * @param string $summary
     * @param string $type
     * @param string $name
     * @param string $value
     * @return string
     */
    private function property(string $summary, string $type, string $name, string $value): string
    {
        return "    /**\n     * {$summary}\n     *\n     * @var {$type}\n     */\n    protected \${$name} = {$value};";
    }

    /**
     * Write a relation
     *
     * @param Relation $relation
     * @param string $namespace
     * @param string $table
     * @return string
     */
    private function relation(Relation $relation, string $namespace, string $table): string
    {
        $type = ucfirst($relation->type);
        $class = $relation->entity === $namespace . '\\' . class_basename($relation->entity) ? class_basename($relation->entity) : "\\{$relation->entity}";
        $keys = [$relation->foreignKey, $relation->localKey, ...($relation->pivot === null ? [] : [$relation->pivot])];
        $one = str_replace('_', ' ', Names::singular(Names::snake($table)));
        $name = str_replace('_', ' ', Names::snake($relation->name));
        $other = str_replace('_', ' ', Names::snake($relation->table));
        $summary = match (true) {
            $relation->type === 'bindTo' => $name === Names::singular($other) ? "Get the {$name} that the {$one} belongs to" : 'Get the ' . Names::singular($other) . " that {$relation->localKey} points at",
            $relation->type === 'bindToMany', $name === $other, $name === Names::singular($other) => "Get the {$name} of the {$one}",
            default => "Get the {$other} that point at the {$one} with {$relation->foreignKey}",
        };

        return "    /**\n     * {$summary}\n     *\n     * @return {$type}\n     */\n    public function {$relation->name}(): {$type}\n    {\n"
            . "        return \$this->{$relation->type}({$class}::class, " . implode(', ', array_map(static fn(string $key): string => "'{$key}'", $keys)) . ");\n    }";
    }

    /**
     * Write a list with one value on each line
     *
     * @param list<string> $values
     * @return string
     */
    private function list(array $values): string
    {
        return $values === [] ? '[]' : "[\n" . implode('', array_map(static fn(string $value): string => "        '{$value}',\n", $values)) . '    ]';
    }
}
