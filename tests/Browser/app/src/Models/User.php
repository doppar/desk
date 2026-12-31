<?php

namespace App\Models;

use Phaseolies\Auth\Authable;

class User extends Authable
{
    protected $table = 'users';

    protected $creatable = ['name', 'email', 'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $unexposable = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];
}
