<?php

namespace Doppar\Desk\Grid\Actions;

use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class ForceDeleteAction extends Action
{
    /**
     * Create an action
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name = 'force-delete'): static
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
        $this->label('Delete forever')
            ->icon('trash')
            ->danger()
            ->ability('forceDelete')
            ->confirm(static fn(int $count): string => Words::count($count, 'Delete this row forever? This cannot be undone.', 'Delete :count rows forever? This cannot be undone.'))
            ->using(static function (Model $record): void {
                if (!$record->forceDelete()) {
                    throw new \RuntimeException(Words::of('The row could not be deleted.'));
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
        return $this->success !== null ? Words::of($this->success) : Words::count($count, ':count row deleted forever.', ':count rows deleted forever.');
    }
}
