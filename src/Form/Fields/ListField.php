<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

abstract class ListField extends Field
{
    protected ?string $separator = null;

    protected ?int $most = null;

    /**
     * Store the values as one line of text with a sign between them, instead of as JSON
     *
     * @param string $separator
     * @return static
     */
    public function separatedBy(string $separator = ','): static
    {
        $this->separator = $separator;

        return $this;
    }

    /**
     * Set how many values there may be
     *
     * @param int $most
     * @return static
     */
    public function max(int $most): static
    {
        $this->most = $most;

        return $this;
    }

    /**
     * Determine if the value is a list
     *
     * @return bool
     */
    public function isList(): bool
    {
        return true;
    }

    /**
     * Get the values of a row
     *
     * @param Model $record
     * @return list<string>
     */
    public function value(Model $record): array
    {
        $stored = $record->{$this->name};

        return $this->read($this->separator !== null && is_string($stored) ? $stored : Json::decode($stored));
    }

    /**
     * Get the values a new row starts with
     *
     * @return list<string>
     */
    public function initial(): array
    {
        return $this->read(parent::initial());
    }

    /**
     * Bring what the browser sent into the form that is compared and checked
     *
     * @param mixed $input
     * @return list<string>
     */
    public function read(mixed $input): array
    {
        $values = array_map(Text::plain(...), array_filter(is_array($input) ? $input : [$input], is_scalar(...)));

        if ($this->separator !== null && $this->separator !== '') {
            $values = array_merge(...array_map(fn(string $value): array => explode((string) $this->separator, $value), array_values($values)));
        }

        $values = array_map(static fn(string $value): string => trim((string) preg_replace('/\s+/u', ' ', $value)), $values);

        return array_values(array_unique(array_filter($values, static fn(string $value): bool => $value !== '')));
    }

    /**
     * Get what is wrong with a value besides the validation rules
     *
     * @param string|list<string> $value
     * @param Model $record
     * @return string|null
     */
    public function problem(string|array $value, Model $record): ?string
    {
        return $this->most !== null && count((array) $value) > $this->most ? Words::of('Use at most :count.', ['count' => $this->most]) : null;
    }

    /**
     * Put the value in the row before it is saved
     *
     * @param Model $record
     * @param string|list<string> $value
     * @param bool $isNew
     * @return void
     */
    public function fill(Model $record, string|array $value, bool $isNew): void
    {
        $values = $this->read($value);

        if ($values !== [] || !$isNew) {
            $this->put($record, $this->name, match (true) {
                $values === [] => null,
                $this->separator !== null => implode($this->separator, $values),
                default => Json::encode($values),
            });
        }
    }

    /**
     * Turn the text of a file into what a person would fill in
     *
     * @param string $text
     * @return list<string>
     */
    public function import(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), explode($this->separator ?: ',', $text)), static fn(string $word): bool => $word !== ''));
    }

    /**
     * Get the HTML that shows a value to somebody who reads
     *
     * @param string|list<string> $value
     * @return string
     */
    protected function display(string|array $value): string
    {
        $tags = array_map(static fn(string $item): string => '<span class="dk-tag">' . Text::escape($item) . '</span>', $this->items((array) $value));

        return '<span class="dk-tags">' . implode('', $tags) . '</span>';
    }
}
