<?php

namespace Doppar\Desk\Meaning;

use Phaseolies\Database\Entity\Model;

final class LearnRow
{
    /**
     * Learn a row again after it changed or was deleted
     *
     * @param Model $record
     * @return void
     */
    public function handle(Model $record): void
    {
        app(Meaning::class)->note($record);
    }
}
