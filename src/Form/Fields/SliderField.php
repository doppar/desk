<?php

namespace Doppar\Desk\Form\Fields;

use Doppar\Desk\Support\Text;

class SliderField extends NumberField
{
    protected int|float|null $least = 0;

    protected int|float|null $most = 100;

    protected int|float $step = 1;

    /**
     * Set the distance between two values
     *
     * @param int|float $step
     * @return static
     */
    public function step(int|float $step): static
    {
        $this->step = $step;

        return $this->decimals(max($this->decimals, strlen(explode('.', (string) $step)[1] ?? '')));
    }

    /**
     * Get the kind of field for the browser
     *
     * @return string
     */
    public function type(): string
    {
        return 'slider';
    }

    /**
     * Get the HTML of the part that people fill in
     *
     * @param string|list<string> $value
     * @param string $attributes
     * @return string
     */
    protected function control(string|array $value, string $attributes): string
    {
        $number = $this->line($value);

        return '<div class="dk-slider"><input type="range" data-control' . $this->attributes([
            'min' => $this->least ?? 0,
            'max' => $this->most ?? 100,
            'step' => $this->step,
            'value' => $number === '' ? ($this->least ?? 0) : $number,
            'data-value' => $number,
            'data-prefix' => $this->prefix,
            'data-suffix' => $this->suffix,
        ]) . "{$attributes}><output for=\"field-" . Text::escape($this->name) . '"></output></div>';
    }
}
