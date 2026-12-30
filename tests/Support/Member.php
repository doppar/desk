<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Auth\Authable;

class Member extends Authable
{
    protected $table = 'members';

    protected $timeStamps = false;

    protected $creatable = ['name', 'email', 'password'];
}
