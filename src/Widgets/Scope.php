<?php

namespace Doppar\Desk\Widgets;

use DateTimeImmutable;
use Doppar\Desk\DeskManager;
use Doppar\Desk\Support\Access;
use Doppar\Desk\Support\Period;

final readonly class Scope
{
    public Period $period;

    public DateTimeImmutable $now;

    /**
     * @param DeskManager $desk
     * @param Access $access
     * @param string $text
     * @param DateTimeImmutable|null $now
     */
    public function __construct(
        public DeskManager $desk,
        public Access $access,
        public string $text,
        ?DateTimeImmutable $now = null,
    ) {
        $this->now = $now ?? new DateTimeImmutable();
        $this->period = (Period::parse($text, $this->now) ?? throw new \LogicException("\"{$text}\" is not a period."))->until($this->now);
    }

    /**
     * Get the period before this one, just as long as the part of this one that has passed
     *
     * @return Period|null
     */
    public function previous(): ?Period
    {
        return Period::before($this->text, $this->now);
    }
}
