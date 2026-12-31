<?php

namespace Doppar\Desk\Generator;

final class Reference
{
    /**
     * @param string $column
     * @param string $table
     * @param string $key
     */
    public function __construct(
        public readonly string $column,
        public readonly string $table,
        public readonly string $key,
    ) {}
}
