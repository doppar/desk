<?php

namespace Doppar\Desk\Generator;

final class Relation
{
    /**
     * @param string $name
     * @param string $type
     * @param string $entity
     * @param string $table
     * @param string $foreignKey
     * @param string $localKey
     * @param string|null $pivot
     * @param string|null $title
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $entity,
        public readonly string $table,
        public readonly string $foreignKey,
        public readonly string $localKey,
        public readonly ?string $pivot = null,
        public readonly ?string $title = null,
    ) {}
}
