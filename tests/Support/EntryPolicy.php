<?php

namespace Doppar\Desk\Tests\Support;

class EntryPolicy
{
    public function update(object $user, Entry $entry): bool
    {
        return (int) $entry->id === 1;
    }

    public function restore(object $user, Entry $entry): bool
    {
        return (int) $entry->id !== 2;
    }

    public function forceDelete(object $user): bool
    {
        return false;
    }
}
