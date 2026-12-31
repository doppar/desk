<?php

namespace Doppar\Desk\Grid\Concerns;

use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;

trait HasLabel
{
    protected ?string $label = null;

    /**
     * Set the text people see
     *
     * @param string $label
     * @return static
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Get the text people see
     *
     * @return string
     */
    public function getLabel(): string
    {
        return Words::of($this->label ?? Text::headline($this->name));
    }

    /**
     * Get the name
     *
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }
}
