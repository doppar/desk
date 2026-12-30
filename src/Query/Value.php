<?php

namespace Doppar\Desk\Query;

final readonly class Value
{
    /**
     * @param string $text
     * @param bool $quoted
     */
    public function __construct(
        public string $text,
        public bool $quoted = false,
    ) {}

    /**
     * Determine if the value is the given keyword, which has to be written without quotes
     *
     * @param string $keyword
     * @return bool
     */
    public function isKeyword(string $keyword): bool
    {
        return !$this->quoted && strtolower($this->text) === $keyword;
    }
}
