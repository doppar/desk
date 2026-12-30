<?php

namespace Doppar\Desk\Support;

use DateTimeImmutable;

final readonly class Period
{
    public const EXAMPLES = ['today', 'yesterday', 'last-7-days', 'last-30-days', 'this-month', 'last-month', 'this-year'];

    /**
     * @param DateTimeImmutable $start
     * @param DateTimeImmutable $end
     */
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {}

    /**
     * Read a period such as "2026", "2026-12", "2026-12-30", "today" or "last-30-days"
     *
     * The end is the first moment after the period.
     *
     * @param string $text
     * @param DateTimeImmutable|null $now
     * @return self|null
     */
    public static function parse(string $text, ?DateTimeImmutable $now = null): ?self
    {
        $text = strtolower(trim($text));
        $today = ($now ?? new DateTimeImmutable())->setTime(0, 0);

        if (preg_match('/^\d{4}$/', $text) === 1) {
            return self::from("{$text}-01-01", '+1 year');
        }

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $text) === 1) {
            return self::from("{$text}-01", '+1 month');
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $match) === 1) {
            return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? self::from($text, '+1 day') : null;
        }

        if (preg_match('/^(last|next)-(\d{1,4})-(day|week|month|year)s?$/', $text, $match) === 1) {
            return $match[1] === 'last'
                ? new self($today->modify("-{$match[2]} {$match[3]}")->modify('+1 day'), $today->modify('+1 day'))
                : new self($today, $today->modify("+{$match[2]} {$match[3]}"));
        }

        return match ($text) {
            'today' => new self($today, $today->modify('+1 day')),
            'yesterday' => new self($today->modify('-1 day'), $today),
            'tomorrow' => new self($today->modify('+1 day'), $today->modify('+2 days')),
            'this-week' => self::around($today->modify('monday this week'), '+1 week'),
            'last-week' => self::around($today->modify('monday last week'), '+1 week'),
            'this-month' => self::around($today->modify('first day of this month'), '+1 month'),
            'last-month' => self::around($today->modify('first day of last month'), '+1 month'),
            'this-year' => self::around($today->modify('first day of january this year'), '+1 year'),
            'last-year' => self::around($today->modify('first day of january last year'), '+1 year'),
            default => null,
        };
    }

    /**
     * Get the period before a written one, just as long as the part of that one that has passed
     *
     * @param string $text
     * @param DateTimeImmutable|null $now
     * @return self|null
     */
    public static function before(string $text, ?DateTimeImmutable $now = null): ?self
    {
        $text = strtolower(trim($text));
        $now ??= new DateTimeImmutable();
        $period = self::parse($text, $now);

        if ($period === null) {
            return null;
        }

        $length = match (true) {
            preg_match('/^(?:last|next)-(\d{1,4})-(day|week|month|year)s?$/', $text, $match) === 1 => "{$match[1]} {$match[2]}",
            preg_match('/^(?:this|last)-(week|month|year)$/', $text, $match) === 1 => "1 {$match[1]}",
            preg_match('/^\d{4}$/', $text) === 1 => '1 year',
            preg_match('/^\d{4}-\d{2}$/', $text) === 1 => '1 month',
            default => '1 day',
        };
        $start = $period->start->modify("-{$length}");
        $isRunning = $period->start <= $now && $now < $period->end;
        $end = $isRunning ? $start->add($period->start->diff($now)) : $period->start;

        return new self($start, min($end, $period->start));
    }

    /**
     * Leave out the days that are still to come
     *
     * @param DateTimeImmutable $now
     * @return self
     */
    public function until(DateTimeImmutable $now): self
    {
        $tomorrow = $now->setTime(0, 0)->modify('+1 day');

        return $this->start <= $now && $tomorrow < $this->end ? new self($this->start, $tomorrow) : $this;
    }

    /**
     * Create a period from the text of its first day
     *
     * @param string $day
     * @param string $length
     * @return self
     */
    private static function from(string $day, string $length): self
    {
        return self::around(new DateTimeImmutable($day), $length);
    }

    /**
     * Create a period from its first day
     *
     * @param DateTimeImmutable $start
     * @param string $length
     * @return self
     */
    private static function around(DateTimeImmutable $start, string $length): self
    {
        $start = $start->setTime(0, 0);

        return new self($start, $start->modify($length));
    }
}
