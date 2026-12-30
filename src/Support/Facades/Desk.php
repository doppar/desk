<?php

namespace Doppar\Desk\Support\Facades;

use Doppar\Desk\DeskManager;
use Phaseolies\Facade\BaseFacade;

class Desk extends BaseFacade
{
    /**
     * Get the registered name of the component.
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return DeskManager::class;
    }
}
