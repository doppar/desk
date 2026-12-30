<?php

namespace Doppar\Desk\Query;

use Phaseolies\Database\Entity\Query\BaseBuilder;

final class Unordered
{
    /**
     * Copy a query without its order, which would decide over the order of its groups
     *
     * @template T of BaseBuilder
     * @param T $query
     * @return T
     */
    public static function copy(BaseBuilder $query): BaseBuilder
    {
        $copy = clone $query;
        \Closure::bind(static function (BaseBuilder $query): void {
            $query->orderBy = [];
        }, null, BaseBuilder::class)($copy);

        return $copy;
    }
}
