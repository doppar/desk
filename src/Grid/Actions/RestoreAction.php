<?php

namespace Doppar\Desk\Grid\Actions;

use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class RestoreAction extends Action
{
    /**
     * Create an action
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name = 'restore'): static
    {
        return new static($name);
    }

    /**
     * Prepare an action class that has its own defaults
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->icon('undo')
            ->ability('restore')
            ->using(static function (Model $record): void {
                if (!$record->restore()) {
                    throw new \RuntimeException(Words::of('The row could not be restored.'));
                }
            });
    }

    /**
     * Get the message to show afterwards
     *
     * @param int $count
     * @return string
     */
    public function message(int $count): string
    {
        return $this->success !== null ? Words::of($this->success) : Words::count($count, ':count row restored.', ':count rows restored.');
    }
}
