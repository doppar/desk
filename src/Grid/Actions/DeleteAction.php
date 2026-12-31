<?php

namespace Doppar\Desk\Grid\Actions;

use Doppar\Desk\Support\Words;
use Phaseolies\Database\Entity\Model;

class DeleteAction extends Action
{
    protected bool $recoverable = false;

    /**
     * Create an action
     *
     * @param string $name
     * @return static
     */
    public static function make(string $name = 'delete'): static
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
        $this->icon('trash')
            ->danger()
            ->ability('delete')
            ->confirm(fn(int $count): string => Words::count($count, 'Delete this row?', 'Delete :count rows?') . ' '
                . match (true) {
                    !$this->recoverable => Words::of('This cannot be undone.'),
                    $count === 1 => Words::of('It can be restored later.'),
                    default => Words::of('They can be restored later.'),
                })
            ->using(static function (Model $record): void {
                if ($record->delete() === false) {
                    throw new \RuntimeException(Words::of('The row could not be deleted.'));
                }
            });
    }

    /**
     * Say that deleted rows can be restored
     *
     * @param bool $recoverable
     * @return static
     */
    public function recoverable(bool $recoverable = true): static
    {
        $this->recoverable = $recoverable;

        return $this;
    }

    /**
     * Get the message to show afterwards
     *
     * @param int $count
     * @return string
     */
    public function message(int $count): string
    {
        return $this->success !== null ? Words::of($this->success) : Words::count($count, ':count row deleted.', ':count rows deleted.');
    }
}
