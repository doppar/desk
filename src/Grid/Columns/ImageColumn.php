<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\TextFilter;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

class ImageColumn extends Column
{
    protected bool $round = false;

    /**
     * Show round pictures, such as the faces of people
     *
     * @param bool $round
     * @return static
     */
    public function round(bool $round = true): static
    {
        $this->round = $round;

        return $this;
    }

    /**
     * Get the name of the icon in the header
     *
     * @return string
     */
    public function icon(): string
    {
        return 'image';
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return TextFilter::make($this->name);
    }

    /**
     * Get a small picture of a row as HTML
     *
     * @param Model $record
     * @return string|null
     */
    public function picture(Model $record): ?string
    {
        $value = Text::plain($this->value($record));

        return $value === '' ? null : $this->format($value, $record);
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
        return '<img class="dk-picture' . ($this->round ? ' dk-picture--round' : '') . '" src="' . Text::escape(Uploads::url(Text::plain($value))) . '" alt="" loading="lazy">';
    }
}
