<?php

namespace Doppar\Desk\History;

use Closure;
use Doppar\Desk\Grid\Columns\TextColumn;
use Phaseolies\Database\Entity\Model;

final class DifferenceColumn extends TextColumn
{
    /**
     * @var Closure(Model): string|null
     */
    private ?Closure $showing = null;

    /**
     * Set how the HTML of a change is made
     *
     * @param Closure(Model): string $showing
     * @return static
     */
    public function showing(Closure $showing): static
    {
        $this->showing = $showing;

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
        $html = $this->showing === null ? '' : ($this->showing)($record);

        return $html === '' ? '<span class="dk-empty">—</span>' : $html;
    }
}
