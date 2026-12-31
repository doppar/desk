<?php

namespace Doppar\Desk\Pages;

class Answers extends Setting
{
    /**
     * Keep the values only for the button that asked for them
     *
     * @return bool
     */
    public function save(): bool
    {
        return true;
    }

    /**
     * Get the value of every field, also of the empty ones
     *
     * @return array<string, mixed>
     */
    public function given(): array
    {
        $values = [];

        foreach ($this->deskFields as $name => $field) {
            $values[$name] = $this->tidy($field, $this->stored()[$name] ?? null);
        }

        return $values;
    }
}
