<?php

namespace Doppar\Desk\Support;

use PDO;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Schema;

final class Table
{
    /**
     * Determine if the table of an entity is there, without a failed query that would end a PostgreSQL transaction
     *
     * @param Model $entity
     * @return bool
     */
    public static function exists(Model $entity): bool
    {
        $table = $entity->getTable();
        $pdo = $entity->getConnection();

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            return Schema::hasTable($table);
        }

        $found = $pdo->prepare('SELECT to_regclass(?)');
        $found->execute([$table]);

        return $found->fetchColumn() !== null;
    }
}
