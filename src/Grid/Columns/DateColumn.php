<?php

namespace Doppar\Desk\Grid\Columns;

use DateTimeImmutable;
use DateTimeInterface;
use Doppar\Desk\Grid\Filters\DateFilter;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Total;
use Doppar\Desk\Support\Text;
use Phaseolies\Database\Entity\Model;

class DateColumn extends Column
{
    protected string $format = 'j M Y, H:i';

    protected bool $relative = false;

    /**
     * Set how the date is written, in the format of PHP
     *
     * @param string $format
     * @return static
     */
    public function pattern(string $format): static
    {
        $this->format = $format;

        return $this;
    }

    /**
     * Show how long ago it was
     *
     * @return static
     */
    public function relative(): static
    {
        $this->relative = true;

        return $this;
    }

    /**
     * Show the earliest date of all rows under the column
     *
     * @return static
     */
    public function earliest(): static
    {
        return $this->total(Total::Earliest);
    }

    /**
     * Show the latest date of all rows under the column
     *
     * @return static
     */
    public function latest(): static
    {
        return $this->total(Total::Latest);
    }

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return DateFilter::make($this->name);
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return 'calendar';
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
        return $this->written($value);
    }

    /**
     * Get the totals that fit the kind of column
     *
     * @return list<Total>
     */
    protected function fittingTotals(): array
    {
        return [Total::Earliest, Total::Latest, Total::Filled, Total::Missing];
    }

    /**
     * Turn a value of the column that stands for all rows into HTML
     *
     * @param Total $total
     * @param mixed $value
     * @return string
     */
    protected function formatTotal(Total $total, mixed $value): string
    {
        return $this->written($value);
    }

    /**
     * Write a date the way people see it
     *
     * @param mixed $value
     * @return string
     */
    private function written(mixed $value): string
    {
        $date = $this->date($value);

        if ($date === null) {
            return Text::escape(Text::plain($value));
        }

        $full = $date->format($this->format);
        $text = $this->relative ? $this->ago($date) : $full;

        return '<time class="dk-date" datetime="' . $date->format('c') . '" title="' . Text::escape($full) . '">' . Text::escape($text) . '</time>';
    }

    /**
     * Read a stored date
     *
     * @param mixed $value
     * @return DateTimeInterface|null
     */
    private function date(mixed $value): ?DateTimeInterface
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }

        try {
            return new DateTimeImmutable(is_numeric($value) ? "@{$value}" : Text::plain($value));
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Get the time between a date and now in words
     *
     * @param DateTimeInterface $date
     * @return string
     */
    private function ago(DateTimeInterface $date): string
    {
        $seconds = time() - $date->getTimestamp();
        $units = ['year' => 31536000, 'month' => 2592000, 'day' => 86400, 'hour' => 3600, 'minute' => 60];

        foreach ($units as $unit => $length) {
            $count = intdiv(abs($seconds), $length);

            if ($count > 0) {
                $words = $count . ' ' . $unit . ($count === 1 ? '' : 's');

                return $seconds > 0 ? "{$words} ago" : "in {$words}";
            }
        }

        return 'just now';
    }

    /**
     * Turn a value into text, a number or a date for a file
     *
     * @param mixed $value
     * @return mixed
     */
    protected function plain(mixed $value): mixed
    {
        return $this->date($value) ?? parent::plain($value);
    }
}
