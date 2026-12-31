<?php

namespace Doppar\Desk\Ask;

final readonly class Answer
{
    /**
     * @param string $filter
     * @param string $sort
     * @param string $missing
     */
    public function __construct(
        public string $filter,
        public string $sort,
        public string $missing,
    ) {}

    /**
     * Read what the assistant wrote, or nothing when it is not an answer
     *
     * @param string $reply
     * @return self|null
     */
    public static function parse(string $reply): ?self
    {
        $start = strpos($reply, '{');
        $end = strrpos($reply, '}');
        $data = $start === false || $end === false || $end < $start ? null : json_decode(substr($reply, $start, $end - $start + 1), true);

        if (!is_array($data)) {
            return null;
        }

        $text = static fn(string $name): string => is_string($data[$name] ?? null) ? trim($data[$name]) : '';

        return new self($text('filter'), $text('sort'), mb_substr($text('missing'), 0, 120));
    }

    /**
     * Determine if there is nothing to show
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->filter === '' && $this->sort === '';
    }
}
