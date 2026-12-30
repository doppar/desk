<?php

namespace Doppar\Desk\Grid\Columns;

use Closure;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\RelationFilter;
use Doppar\Desk\Grid\Filters\TextFilter;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

class TextColumn extends Column
{
    protected ?int $limit = null;

    protected bool $strong = false;

    protected bool $mono = false;

    protected bool $avatar = false;

    protected string|Closure|null $image = null;

    /**
     * Cut longer text off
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
     * Make the text stand out
     *
     * @return static
     */
    public function strong(): static
    {
        $this->strong = true;

        return $this;
    }

    /**
     * Show the text in a monospaced font
     *
     * @return static
     */
    public function mono(): static
    {
        $this->mono = true;

        return $this;
    }

    /**
     * Show a picture before the text, or the initials when there is none
     *
     * @param string|Closure(Model): ?string|null $image
     * @return static
     */
    public function avatar(string|Closure|null $image = null): static
    {
        $this->avatar = true;
        $this->image = $image;

        return $this;
    }

    /**
     * Get the value as HTML
     *
     * @param Model $record
     * @return string
     */
    public function html(Model $record): string
    {
        $html = parent::html($record);

        return $this->avatar ? '<span class="dk-person">' . $this->picture($record) . '<span class="dk-person__text">' . $html . '</span></span>' : $html;
    }

    /**
     * Get the picture of a row, or its initials
     *
     * @param Model $record
     * @return string|null
     */
    public function picture(Model $record): ?string
    {
        if (!$this->avatar) {
            return null;
        }

        $name = Text::plain($this->value($record));
        $address = Text::plain($this->image instanceof Closure ? ($this->image)($record) : ($this->image === null ? null : $record->{$this->image}));

        return preg_match('#^(https?://|/(?!/))#i', $address) === 1
            ? '<img class="dk-avatar" src="' . Text::escape($address) . '" alt="" loading="lazy" referrerpolicy="no-referrer">'
            : '<span class="dk-avatar dk-avatar--' . crc32($name) % 6 . '" aria-hidden="true">' . Text::escape(Text::initials($name)) . '</span>';
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return $this->relation() === null ? 'text' : 'link';
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return $this->relation() === null
            ? TextFilter::make($this->name)
            : RelationFilter::make((string) $this->relation())->column($this->name);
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
        $text = Text::plain($value);
        $short = $this->limit === null ? $text : mb_strimwidth($text, 0, $this->limit, '…');
        $class = trim(($this->strong ? 'dk-strong ' : '') . ($this->mono ? 'dk-mono' : ''));
        $title = $short === $text ? '' : ' title="' . Text::escape($text) . '"';

        return $class . $title === '' ? Text::escape($short) : '<span class="' . $class . '"' . $title . '>' . Text::escape($short) . '</span>';
    }
}
