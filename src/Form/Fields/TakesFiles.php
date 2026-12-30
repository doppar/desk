<?php

namespace Doppar\Desk\Form\Fields;

use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\File;

interface TakesFiles
{
    /**
     * Keep a file that somebody chose, until the form is saved
     *
     * @param File $file
     * @return array<string, mixed>
     * @throws \InvalidArgumentException
     */
    public function upload(File $file): array;

    /**
     * Clean up after the row is saved
     *
     * @param Model $record
     * @return void
     */
    public function keep(Model $record): void;

    /**
     * Remove what was stored for a row that could not be saved
     *
     * @return void
     */
    public function undo(): void;

    /**
     * Remove the files of a row that is gone
     *
     * @param Model $record
     * @return void
     */
    public function discard(Model $record): void;
}
