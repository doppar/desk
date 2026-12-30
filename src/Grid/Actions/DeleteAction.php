<?php

namespace Doppar\Desk\Grid\Actions;

use Phaseolies\Database\Entity\Model;

class DeleteAction extends Action
{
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
            ->confirm(static fn(int $count): string => $count === 1
                ? 'Delete this row? This cannot be undone.'
                : 'Delete ' . number_format($count) . ' rows? This cannot be undone.')
            ->using(static function (Model $record): void {
                if ($record->delete() === false) {
                    throw new \RuntimeException('The row could not be deleted.');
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
        return $this->success ?? number_format($count) . ($count === 1 ? ' row' : ' rows') . ' deleted.';
    }
}
