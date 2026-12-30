<?php

namespace Doppar\Desk\Sheets;

interface SheetWriter
{
    /**
     * Add a row
     *
     * @param list<mixed> $cells
     * @return void
     */
    public function row(array $cells): void;

    /**
     * Send what is left of the file
     *
     * @return void
     */
    public function finish(): void;
}
