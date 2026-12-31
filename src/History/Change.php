<?php

namespace Doppar\Desk\History;

use Doppar\Desk\Support\Json;
use Phaseolies\Database\Entity\Model;

class Change extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const DELETED = 'deleted';

    public const RESTORED = 'restored';

    public const ERASED = 'erased';

    protected $table = 'desk_changes';

    protected $timeStamps = false;

    /**
     * Get what changed, by the name of the field
     *
     * @return array<string, array<string, mixed>>
     */
    public function changes(): array
    {
        $changes = [];

        foreach (Json::decode($this->changes) as $name => $values) {
            if (is_array($values)) {
                $changes[(string) $name] = $values;
            }
        }

        return $changes;
    }
}
