<?php

namespace Doppar\Desk\Generator;

use Doppar\Desk\Support\Text;

final class ResourceWriter
{
    private const SHOWN = 8;

    private const PICTURES = '/(^|_)(image|photo|picture|avatar|logo|thumbnail)$/';

    private const CODES = '/(^|_)(year|code|zip|phone|mobile|tel|number|no|id)$/';

    private const COLORS = [
        'success' => ['active', 'paid', 'published', 'approved', 'completed', 'complete', 'done', 'delivered', 'accepted', 'enabled', 'open', 'success', 'resolved', 'confirmed'],
        'warning' => ['pending', 'waiting', 'on_hold', 'review', 'in_review', 'processing', 'unpaid', 'partial', 'overdue'],
        'danger' => ['cancelled', 'canceled', 'failed', 'rejected', 'blocked', 'banned', 'expired', 'refunded', 'deleted', 'error', 'urgent'],
        'info' => ['new', 'sent', 'shipped', 'scheduled', 'in_progress', 'running'],
    ];

    private const ICONS = [
        'users' => 'user|customer|client|member|employee|person|people|author|contact|student|teacher|patient|staff|subscriber',
        'cart' => 'order|cart|purchase|sale|invoice|payment|transaction',
        'box' => 'product|item|stock|inventory|package|shipment',
        'folder' => 'category|group|collection|department|project',
        'tag' => 'tag|label|brand|coupon|discount',
        'file' => 'post|article|page|document|report|note|contract',
        'message' => 'comment|message|reply|review|ticket|feedback',
        'building' => 'company|office|branch|store|shop|warehouse|supplier|hotel|school|country|city|address|location',
        'calendar' => 'event|booking|appointment|reservation|schedule|holiday',
        'image' => 'image|photo|picture|gallery|album|banner|slide',
        'settings' => 'setting|option|config',
        'book' => 'book|course|lesson|library',
    ];

    /**
     * Write the class of a resource
     *
     * @param Entity $entity
     * @param list<string> $covered
     * @param list<string> $taken
     * @return string
     */
    public function write(Entity $entity, array $covered = [], array $taken = []): string
    {
        $class = "{$entity->name()}Resource";
        $columns = $this->columns($entity);
        $fields = array_values(array_filter(array_map(fn(Column $column): ?array => $this->field($entity, $column), $entity->table->columns)));
        $related = array_values(array_filter($entity->relations, static fn(Relation $relation): bool => in_array($relation->type, ['linkMany', 'bindToMany'], true) && in_array($relation->entity, $covered, true)));
        $imports = [
            'Doppar\\Desk\\Grid\\Actions\\DeleteAction',
            'Doppar\\Desk\\Grid\\Grid',
            'Doppar\\Desk\\Resource',
            ...array_map(static fn(array $column): string => "Doppar\\Desk\\Grid\\Columns\\{$column[0]}", $columns),
            ...array_map(static fn(array $field): string => "Doppar\\Desk\\Form\\Fields\\{$field[0]}", $fields),
            ...($fields === [] ? [] : ['Doppar\\Desk\\Form\\Form']),
            ...($related === [] ? [] : ['Doppar\\Desk\\Related\\RelatedGrid']),
        ];
        $names = array_map(static fn(string $import): string => strtolower(class_basename($import)), $imports);
        $short = in_array(strtolower($entity->name()), [...$names, strtolower($class)], true) ? "{$entity->name()}Entity" : $entity->name();
        $uses = array_unique(array_map(static fn(string $import): string => "use {$import};", $imports));
        $uses[] = $short === $entity->name() ? "use {$entity->class};" : "use {$entity->class} as {$short};";
        sort($uses);

        return strtr($this->template(), [
            '{imports}' => implode("\n", $uses),
            '{class}' => $class,
            '{entity}' => $short,
            '{properties}' => $this->properties($entity, $taken),
            '{columns}' => implode("\n", array_map(static fn(array $column): string => str_repeat(' ', 16) . "{$column[0]}::make({$column[1]},", $columns)),
            '{sort}' => $this->order($entity),
            '{form}' => $fields === [] ? '' : strtr($this->formTemplate(), [
                '{fields}' => implode("\n", array_map(static fn(array $field): string => str_repeat(' ', 12) . "{$field[0]}::make({$field[1]},", $fields)),
            ]),
            '{related}' => $related === [] ? '' : strtr($this->relatedTemplate(), [
                '{grids}' => implode("\n", array_map(static fn(Relation $relation): string => str_repeat(' ', 12) . "RelatedGrid::make('{$relation->name}'),", $related)),
            ]),
        ]);
    }

    /**
     * Write the properties that differ from what the panel works out itself
     *
     * @param Entity $entity
     * @param list<string> $taken
     * @return string
     */
    private function properties(Entity $entity, array $taken): string
    {
        $word = Names::singular(Names::snake($entity->table->name));
        $usual = Text::headline($entity->name());
        $singular = $entity->isNew ? Text::headline($word) : $usual;
        $plural = $entity->isNew ? Text::headline(Names::plural($word)) : Text::plural($usual);
        $slug = Text::slug($plural);
        $last = (string) preg_replace('/^.*_/', '', $entity->isNew ? $word : Names::snake($entity->name()));
        $icon = array_find_key(self::ICONS, static fn(string $words): bool => in_array($last, explode('|', $words), true));
        $lines = [
            ...(in_array($slug, $taken, true) ? ["?string \$slug = '{$slug}-table'"] : []),
            ...($plural === Text::plural($singular) ? [] : ["?string \$label = '{$plural}'"]),
            ...($singular === $usual ? [] : ["?string \$singular = '{$singular}'"]),
            ...($entity->title === null ? [] : ["?string \$title = '{$entity->title}'"]),
            ...($icon === null ? [] : ["string \$icon = '{$icon}'"]),
        ];

        return $lines === [] ? '' : "\n" . implode("\n", array_map(static fn(string $line): string => "    protected {$line};\n", $lines));
    }

    /**
     * Get the order that shows the newest rows first, or the order of the keys when they do not count up
     *
     * @param Entity $entity
     * @return string
     */
    private function order(Entity $entity): string
    {
        $key = $entity->table->keys[0];

        return match (true) {
            in_array(($entity->table->columns[$key] ?? null)?->kind, [Kind::Integer, null], true) => "-{$key}",
            Columns::isMoment($entity->table, 'created_at') => '-created_at',
            default => $key,
        };
    }

    /**
     * Get the columns of the grid, where only the first ones show until somebody asks for more
     *
     * @param Entity $entity
     * @return list<array{0: string, 1: string}>
     */
    private function columns(Entity $entity): array
    {
        $ranked = [];

        foreach ($entity->table->columns as $name => $column) {
            $line = $this->column($entity, $column);

            if ($line !== null) {
                $ranked[] = [match (true) {
                    $entity->table->keys === [$name] => 0,
                    $name === $entity->title => 1,
                    Columns::isTime($name) => 3,
                    default => 2,
                }, $line, $column];
            }
        }

        usort($ranked, static fn(array $one, array $two): int => $one[0] <=> $two[0]);
        $shown = 0;
        $lines = [];

        foreach ($ranked as [$rank, [$type, $chain], $column]) {
            $isShown = $column->name === 'created_at' || ($rank < 3 && $column->kind !== Kind::LongText && $shown < self::SHOWN);
            $shown += $isShown ? 1 : 0;
            $lines[] = [$type, $isShown || $rank === 1 ? $chain : "{$chain}->hidden()"];
        }

        return $lines;
    }

    /**
     * Get the column class and its settings for a column of the table
     *
     * @param Entity $entity
     * @param Column $column
     * @return array{0: string, 1: string}|null
     */
    private function column(Entity $entity, Column $column): ?array
    {
        $name = "'{$column->name}')";
        $word = Names::snake($column->name);
        $relation = $entity->relationOf($column->name);

        if ($entity->table->keys === [$column->name]) {
            return ['TextColumn', $name . ($word === 'id' ? "->label('ID')" : '') . '->mono()->sortable()'];
        }

        if ($relation !== null && $relation->title !== null) {
            return ['TextColumn', "'{$relation->name}.{$relation->title}')->sortable()->searchable()->filterable()"];
        }

        if (Columns::isSecret($column->name) || in_array($column->kind, [Kind::Binary, Kind::Json], true) || ($entity->keepsDeleted() && $column->name === 'deleted_at')) {
            return null;
        }

        $isTitle = $column->name === $entity->title;

        return match (true) {
            $relation !== null => ['TextColumn', "{$name}->mono()->sortable()->filterable()"],
            $isTitle => ['TextColumn', "{$name}->strong()->sortable()->searchable()->filterable()"],
            $column->kind === Kind::Options => ['BadgeColumn', $name . $this->options($column) . '->sortable()->filterable()'],
            $column->kind === Kind::Boolean => ['BooleanColumn', $name . $this->label($word) . '->sortable()->filterable()'],
            $column->kind === Kind::Moment => ['DateColumn', $name . $this->label($word) . '->relative()->sortable()->filterable()'],
            $column->kind === Kind::Date => ['DateColumn', "{$name}->pattern('j M Y')->sortable()->filterable()"],
            $column->kind === Kind::Decimal => ['NumberColumn', "{$name}->decimals(" . ($column->decimals ?? 2) . ')->sortable()->filterable()'],
            $column->kind === Kind::Integer && preg_match(self::CODES, $word) !== 1 => ['NumberColumn', "{$name}->sortable()->filterable()"],
            $column->kind === Kind::LongText => ['TextColumn', "{$name}->limit(80)->filterable()"],
            $column->kind === Kind::Text && preg_match(self::PICTURES, $word) === 1 => ['ImageColumn', $name],
            $column->isUnique, $word === 'email' => ['TextColumn', "{$name}->sortable()->searchable()->filterable()"],
            default => ['TextColumn', "{$name}->sortable()->filterable()"],
        };
    }

    /**
     * Get the field class and its settings for a column of the table
     *
     * @param Entity $entity
     * @param Column $column
     * @return array{0: string, 1: string}|null
     */
    private function field(Entity $entity, Column $column): ?array
    {
        $isKey = $entity->table->keys === [$column->name];

        if (!in_array($column->name, $entity->creatable, true) || Columns::isAutomatic($column) || $column->kind === Kind::Binary || (Columns::isTime($column->name) && $column->isOptional())) {
            return null;
        }

        $relation = $entity->relationOf($column->name);
        $name = "'{$column->name}')";
        $word = Names::snake($column->name);

        if ($relation !== null) {
            $title = $relation->title ?? $relation->foreignKey;

            return ['RelationField', "'{$relation->name}')" . ($title === 'name' ? '' : "->title('{$title}')") . ($column->isNullable ? '' : '->required()') . ($isKey ? '->onlyOnCreate()' : '')];
        }

        if ($word === 'password') {
            return ['PasswordField', $name . ($column->isNullable ? '' : '->required()')];
        }

        if (Columns::isSecret($column->name)) {
            return $column->isOptional() ? null : ['TextField', "{$name}->required()->onlyOnCreate()"];
        }

        [$type, $chain] = $this->input($entity, $column, $word);

        return [$type, $name . $this->label($word) . $chain . $this->demands($column, $type, $isKey) . ($isKey ? '->onlyOnCreate()' : '') . (in_array($type, ['NumberField', 'DateField', 'TimeField', 'SelectField', 'ColorField'], true) ? '->half()' : '')];
    }

    /**
     * Get the field that fits the kind and the name of a column
     *
     * @param Entity $entity
     * @param Column $column
     * @param string $word
     * @return array{0: string, 1: string}
     */
    private function input(Entity $entity, Column $column, string $word): array
    {
        $isText = $column->kind === Kind::Text;
        $max = $column->length === null || $column->length < 1 ? '' : "->max({$column->length})";

        return match (true) {
            $column->kind === Kind::Options => ['SelectField', $this->options($column)],
            $column->kind === Kind::Boolean => ['ToggleField', ''],
            $column->kind === Kind::Moment => ['DateField', '->withTime()'],
            $column->kind === Kind::Date => ['DateField', ''],
            $column->kind === Kind::Time => ['TimeField', ''],
            $column->kind === Kind::Json => ['CodeField', '->asJson()'],
            $column->kind === Kind::Decimal => ['NumberField', '->decimals(' . $this->decimals($column) . ')' . ($column->isUnsigned ? '->between(0)' : '')],
            $column->kind === Kind::Integer => ['NumberField', $column->isUnsigned ? '->between(0)' : ''],
            preg_match('/(^|_)markdown$/', $word) === 1 => ['MarkdownField', ''],
            $column->kind === Kind::LongText => ['TextareaField', ''],
            $isText && preg_match('/(^|_)e?mail$/', $word) === 1 => ['TextField', "->email(){$max}"],
            $isText && preg_match('/(^|_)colou?r$/', $word) === 1 && in_array($column->length, [null, 7], true) => ['ColorField', ''],
            $isText && preg_match('/(^|_)(phone|mobile|tel)$/', $word) === 1 => ['TextField', "->tel(){$max}"],
            $isText && preg_match('/(^|_)(url|website|homepage)$/', $word) === 1 => ['TextField', "->url(){$max}"],
            $isText && preg_match(self::PICTURES, $word) === 1 => ['ImageField', ''],
            $isText && preg_match('/(^|_)(file|attachment)$/', $word) === 1 => ['FileField', ''],
            $word === 'slug' && $entity->title !== null => ['TextField', "->slugFrom('{$entity->title}'){$max}"],
            default => ['TextField', $max],
        };
    }

    /**
     * Get the label of a switch or a time, whose column has a word that people do not say, such as "is_active"
     *
     * @param string $word
     * @return string
     */
    private function label(string $word): string
    {
        $short = preg_match('/^is_(.+)$|^(.+)_at$/', $word, $parts) === 1 ? Text::headline($parts[1] . ($parts[2] ?? '')) : '';

        return $short === '' ? '' : "->label('{$short}')";
    }

    /**
     * Get the settings for what the table demands of a value, and for the value a new row starts with
     *
     * @param Column $column
     * @param string $type
     * @param bool $isKey
     * @return string
     */
    private function demands(Column $column, string $type, bool $isKey): string
    {
        $default = $column->default;
        $isBlank = $default === '' && in_array($type, ['TextField', 'TextareaField'], true);
        $isKnown = $default !== null && $default !== '' && preg_match('/^0000-00-00/', $default) !== 1;

        return match (true) {
            $type === 'ToggleField', $column->isNullable => '',
            $isBlank => '->notNull()',
            default => '->required()',
        } . (($column->isUnique || $isKey) && $type !== 'ToggleField' ? '->unique()' : '') . match (true) {
            $type === 'ToggleField' => in_array($default, ['1', 'true'], true) ? '->default(true)' : '',
            $column->isNow() => "->default(fn(): string => date('" . ($column->kind === Kind::Date ? 'Y-m-d' : 'Y-m-d H:i') . "'))",
            $isKey && $column->length === 36 && !$isKnown => '->default(fn(): string => str()->uuid())',
            !$isKnown => '',
            $type === 'NumberField' && is_numeric($default) => '->default(' . ($default + 0) . ')',
            default => '->default(' . var_export($default, true) . ')',
        };
    }

    /**
     * Get the settings for the values that a column allows
     *
     * @param Column $column
     * @return string
     */
    private function options(Column $column): string
    {
        $values = array_map(static fn(string $value): string => var_export($value, true), $column->options);
        $colors = [];

        foreach ($column->options as $value) {
            $color = array_find_key(self::COLORS, static fn(array $words): bool => in_array(Names::snake($value), $words, true));

            if ($color !== null) {
                $colors[] = var_export($value, true) . " => '{$color}'";
            }
        }

        return '->options([' . implode(', ', $values) . '])' . ($colors === [] ? '' : '->colors([' . implode(', ', $colors) . '])');
    }

    /**
     * Get how many decimals a column keeps
     *
     * @param Column $column
     * @return int
     */
    private function decimals(Column $column): int
    {
        return $column->decimals ?? (preg_match('/(price|cost|total|amount|fee|balance|salary|budget|discount)$/', Names::snake($column->name)) === 1 ? 2 : 6);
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
            {properties}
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
                        ->sort('{sort}');
                }{form}{related}
            }

            PHP;
    }

    /**
     * Get the text around the fields
     *
     * @return string
     */
    private function formTemplate(): string
    {
        return <<<'PHP'


                /**
                 * Describe the form that creates and changes a row
                 *
                 * @param Form $form
                 * @return Form
                 */
                public function form(Form $form): Form
                {
                    return $form->fields([
            {fields}
                    ]);
                }
            PHP;
    }

    /**
     * Get the text around the related rows
     *
     * @return string
     */
    private function relatedTemplate(): string
    {
        return <<<'PHP'


                /**
                 * List the relations whose rows show on the page of a row
                 *
                 * @return list<RelatedGrid>
                 */
                public function related(): array
                {
                    return [
            {grids}
                    ];
                }
            PHP;
    }
}
