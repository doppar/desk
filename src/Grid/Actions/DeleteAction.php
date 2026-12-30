<?php

namespace Doppar\Desk\Grid\Actions;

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
            ->confirm(fn(int $count): string => ($count === 1 ? 'Delete this row? ' : 'Delete ' . number_format($count) . ' rows? ')
                . match (true) {
                    !$this->recoverable => 'This cannot be undone.',
                    $count === 1 => 'It can be restored later.',
                    default => 'They can be restored later.',
                })
            ->using(static function (Model $record): void {
                if ($record->delete() === false) {
                    throw new \RuntimeException('The row could not be deleted.');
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
        return $this->success ?? number_format($count) . ($count === 1 ? ' row' : ' rows') . ' deleted.';
    }
}
