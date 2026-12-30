<?php

namespace Doppar\Desk\Tests\Support;

use Phaseolies\Database\Entity\Model;

class Sample extends Model
{
    protected $table = 'samples';

    protected $connection = 'default';

    protected $timeStamps = false;

    protected $creatable = ['name', 'starts', 'month', 'week', 'color', 'volume', 'plan', 'agree', 'origin', 'words', 'days', 'rights', 'settings', 'items', 'code', 'notes'];
}
