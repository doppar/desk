<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\RelationFilter;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class TagsColumn extends Column
{
    protected int $limit = 3;

    /**
     * Show this many tags and count the others
     *
     * @param int $limit
     * @return static
     */
    public function limit(int $limit): static
    {
        $this->limit = $limit;

        return $this;
    }

    /**
     * Get the value of a row
     *
     * @param Model $record
     * @return mixed
     */
    public function value(Model $record): mixed
    {
        if ($this->using !== null || $this->relation() === null) {
            return parent::value($record);
        }

        $tags = [];

        foreach ($this->read($record, $this->relation()) ?? [] as $related) {
            $tags[] = $related->{$this->attribute()};
        }

        return $tags;
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return RelationFilter::make((string) ($this->relation() ?? $this->name))->column($this->name);
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return 'tag';
    }

    /**
     * Turn a value into HTML
     *
     * @param mixed $value
     * @param Model $record
     * @return string
     */
    protected function format(mixed $value, Model $record): string
    {
        $tags = array_values(array_map(Text::plain(...), is_iterable($value) ? [...$value] : [$value]));
        $more = count($tags) - $this->limit;
        $html = implode('', array_map(
            static fn(string $tag): string => '<span class="dk-tag">' . Text::escape($tag) . '</span>',
            array_slice($tags, 0, $this->limit)
        ));

        if ($more > 0) {
            $html .= '<span class="dk-tag dk-tag--more" title="' . Text::escape(Words::list(array_slice($tags, $this->limit))) . "\">+{$more}</span>";
        }

        return '<span class="dk-tags">' . $html . '</span>';
    }

    /**
     * Determine if the value can be changed in the grid
     *
     * @return bool
     */
    public function isEditable(): bool
    {
        return false;
    }
}
