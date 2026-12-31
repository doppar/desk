<?php

namespace Doppar\Desk\Meaning;

use Closure;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

final readonly class Subject
{
    private const MAX_LENGTH = 2000;

    public string $topic;

    /**
     * @param class-string<Model> $entity
     * @param list<string> $columns
     * @param string|null $topic
     */
    public function __construct(
        public string $entity,
        public array $columns,
        ?string $topic = null,
    ) {
        $this->topic = $topic ?? 'desk-' . substr(hash('sha256', implode(',', $columns)), 0, 16);
    }

    /**
     * Get the name of the subject among all that are learned
     *
     * @return string
     */
    public function key(): string
    {
        return "{$this->entity}@{$this->topic}";
    }

    /**
     * Get the relations that the text needs
     *
     * @return list<string>
     */
    public function relations(): array
    {
        $relations = array_map(static fn(string $column): string => (string) substr($column, 0, (int) strrpos($column, '.')), $this->columns);

        return array_values(array_unique(array_filter($relations)));
    }

    /**
     * Get what a row says in the chosen columns, with the related rows that may be named
     *
     * @param Model $record
     * @param Closure(Model): bool $mayName
     * @return string
     */
    public function textOf(Model $record, Closure $mayName): string
    {
        $parts = array_map(fn(string $column): string => $this->read($record, explode('.', $column), $mayName, true), $this->columns);

        return mb_substr(implode('. ', array_filter($parts, static fn(string $part): bool => $part !== '')), 0, self::MAX_LENGTH);
    }

    /**
     * Read a value of a row or of the rows that belong to it, without any HTML
     *
     * @param mixed $value
     * @param list<string> $path
     * @param Closure(Model): bool $mayName
     * @param bool $isStart
     * @return string
     */
    private function read(mixed $value, array $path, Closure $mayName, bool $isStart = false): string
    {
        if (is_iterable($value)) {
            $texts = [];

            foreach ($value as $item) {
                $texts[] = $this->read($item, $path, $mayName);
            }

            return implode(', ', array_filter($texts, static fn(string $text): bool => $text !== ''));
        }

        if ($path !== []) {
            return $value instanceof Model && ($isStart || $mayName($value)) ? $this->read($value->{$path[0]}, array_slice($path, 1), $mayName) : '';
        }

        $text = html_entity_decode(strip_tags(str_replace('<', ' <', Text::plain($value))), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
