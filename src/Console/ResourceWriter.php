<?php

namespace Doppar\Desk\Console;

use Doppar\Desk\Query\Related;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\BindTo;

final class ResourceWriter
{
    private const TITLES = ['title', 'name', 'label', 'subject', 'email'];

    private const SECRETS = '/password|secret|token|recovery|otp/i';

    /**
     * Write the class of a resource
     *
     * @param Model $model
     * @param list<string> $columns
     * @return string
     */
    public function write(Model $model, array $columns): string
    {
        $entity = $model::class;
        $short = class_basename($entity);
        $title = array_values(array_intersect(self::TITLES, $columns))[0] ?? null;
        $used = [];
        $lines = [];

        foreach ($columns as $column) {
            $line = $this->column($model, $column, $title);

            if ($line === null) {
                continue;
            }

            [$type, $chain] = $line;
            $used[] = $type;
            $lines[] = str_repeat(' ', 16) . "{$type}::make({$chain},";
        }

        $imports = array_map(
            static fn(string $type): string => "use Doppar\\Desk\\Grid\\Columns\\{$type};",
            array_values(array_unique($used))
        );
        array_push(
            $imports,
            "use {$entity};",
            'use Doppar\\Desk\\Grid\\Actions\\DeleteAction;',
            'use Doppar\\Desk\\Grid\\Grid;',
            'use Doppar\\Desk\\Resource;'
        );
        sort($imports);

        return strtr($this->template(), [
            '{imports}' => implode("\n", $imports),
            '{class}' => "{$short}Resource",
            '{entity}' => $short,
            '{title}' => $title === null ? '' : "\n    protected ?string \$title = '{$title}';\n",
            '{columns}' => implode("\n", $lines),
            '{sort}' => $model->getKeyName(),
        ]);
    }

    /**
     * Get the column class and its settings for a column of the table
     *
     * @param Model $model
     * @param string $column
     * @param string|null $title
     * @return array{0: string, 1: string}|null
     */
    private function column(Model $model, string $column, ?string $title): ?array
    {
        if (preg_match(self::SECRETS, $column) === 1) {
            return null;
        }

        $name = "'{$column}')";

        if ($column === $model->getKeyName()) {
            return ['TextColumn', "{$name}->label('ID')->mono()->sortable()"];
        }

        $related = $this->relatedTitle($model, $column);

        if ($related !== null) {
            return ['TextColumn', "'{$related}')->sortable()->searchable()->filterable()"];
        }

        return match (true) {
            $column === $title => ['TextColumn', "{$name}->strong()->sortable()->searchable()"],
            str_ends_with($column, '_at') => ['DateColumn', "{$name}->relative()->sortable()->filterable()"],
            preg_match('/^(is|has)_/', $column) === 1 => ['BooleanColumn', "{$name}->sortable()->filterable()"],
            preg_match('/(price|cost|total|amount|stock|quantity|count)$/', $column) === 1 => ['NumberColumn', "{$name}->sortable()->filterable()"],
            default => ['TextColumn', "{$name}->sortable()->filterable()"],
        };
    }

    /**
     * Get the column that names the row a key points at, such as "category.name" for "category_id"
     *
     * @param Model $model
     * @param string $column
     * @return string|null
     */
    private function relatedTitle(Model $model, string $column): ?string
    {
        $relation = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', substr($column, 0, -3)))));

        if (!str_ends_with($column, '_id') || !method_exists($model, $relation) || !$model->{$relation}() instanceof BindTo) {
            return null;
        }

        $related = Related::entity($model);
        $columns = (new Database($related->getConnectionName()))->getTableColumns($related->getTable());
        $title = array_values(array_intersect(self::TITLES, $columns))[0] ?? null;

        return $title === null ? null : "{$relation}.{$title}";
    }

    /**
     * Get the text around the columns
     *
     * @return string
     */
    private function template(): string
    {
        return <<<'PHP'
            <?php

            namespace App\Desk;

            {imports}

            class {class} extends Resource
            {
                protected string $entity = {entity}::class;
            {title}
                /**
                 * Describe the grid of the resource
                 *
                 * @param Grid $grid
                 * @return Grid
                 */
                public function grid(Grid $grid): Grid
                {
                    return $grid
                        ->columns([
            {columns}
                        ])
                        ->actions([
                            DeleteAction::make(),
                        ])
                        ->sort('-{sort}');
                }
            }

            PHP;
    }
}
