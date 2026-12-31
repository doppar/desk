<?php

namespace Doppar\Desk\Overview;

use Phaseolies\Database\Entity\Model;

interface Entry
{
    /**
     * Get the name
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Get the label
     *
     * @return string
     */
    public function getLabel(): string;

    /**
     * Get the HTML that shows the value of a row, or nothing when there is no value
     *
     * @param Model $record
     * @param Presenter $presenter
     * @return string
     */
    public function show(Model $record, Presenter $presenter): string;

    /**
     * Determine if the value needs the whole width of its block
     *
     * @return bool
     */
    public function isWide(): bool;
}
