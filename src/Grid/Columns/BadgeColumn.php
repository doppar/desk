<?php

namespace Doppar\Desk\Grid\Columns;

use Doppar\Desk\Grid\Concerns\HasOptions;
use Doppar\Desk\Grid\Filters\Filter;
use Doppar\Desk\Grid\Filters\SelectFilter;
use Doppar\Desk\Support\Icon;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class BadgeColumn extends Column
{
    use HasOptions;

    /**
     * Create the filter that fits the kind of column
     *
     * @return Filter
     */
    protected function newFilter(): Filter
    {
        return SelectFilter::make($this->name)->options($this->options)->colors($this->colors)->icons($this->icons);
    }

    /**
     * Get the icon of the kind of value
     *
     * @return string
     */
    public function icon(): string
    {
        return 'status';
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
        $stored = Text::plain($value);

        return '<span class="dk-badge dk-badge--' . Text::escape($this->colorOf($stored)) . '">'
            . Icon::svg($this->iconOf($stored)) . Text::escape($this->labelOf($stored)) . '</span>';
    }

    /**
     * Describe how the value is changed in the browser
     *
     * @param Model $record
     * @return array<string, mixed>
     */
    public function editor(Model $record): array
    {
        $options = [];

        foreach ($this->getOptions() as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label, 'color' => $this->colorOf($value), 'icon' => $this->iconOf($value)];
        }

        return ['type' => 'select', 'value' => Text::plain($record->{$this->name}), 'options' => $options];
    }

    /**
     * Turn the value from the browser into the one to store
     *
     * @param string $value
     * @return mixed
     */
    public function parse(string $value): mixed
    {
        if (!array_key_exists($value, $this->options)) {
            throw new \InvalidArgumentException(Words::of('Pick one of the options.'));
        }

        return $value;
    }

    /**
     * Turn a value into text, a number or a date for a file
     *
     * @param mixed $value
     * @return mixed
     */
    protected function plain(mixed $value): mixed
    {
        $stored = Text::plain($value);

        return $this->labelOf($stored);
    }
}
