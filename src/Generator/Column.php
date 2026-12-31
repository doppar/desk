<?php

namespace Doppar\Desk\Generator;

final class Column
{
    /**
     * @param string $name
     * @param Kind $kind
     * @param bool $isNullable
     * @param string|null $default
     * @param bool $isFilled
     * @param int|null $length
     * @param int|null $decimals
     * @param list<string> $options
     * @param bool $isUnsigned
     * @param bool $isUnique
     */
    public function __construct(
        public readonly string $name,
        public readonly Kind $kind = Kind::Text,
        public readonly bool $isNullable = true,
        public readonly ?string $default = null,
        public readonly bool $isFilled = false,
        public readonly ?int $length = null,
        public readonly ?int $decimals = null,
        public readonly array $options = [],
        public readonly bool $isUnsigned = false,
        public readonly bool $isUnique = false,
    ) {}

    /**
     * Determine if a new row can leave the column out
     *
     * @return bool
     */
    public function isOptional(): bool
    {
        return $this->isNullable || $this->isFilled || $this->default !== null;
    }

    /**
     * Determine if the database fills the column with the current time
     *
     * @return bool
     */
    public function isNow(): bool
    {
        return $this->isFilled && ($this->kind === Kind::Moment || $this->kind === Kind::Date);
    }
}
