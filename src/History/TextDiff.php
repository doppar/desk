<?php

namespace Doppar\Desk\History;

use Doppar\Desk\Support\Text;

final class TextDiff
{
    private const WORK = 400000;

    private const AROUND = 60;

    private const LONGEST = 3000;

    /**
     * Get the HTML of a text with the words that were taken out and added
     *
     * @param string $before
     * @param string $after
     * @return string
     */
    public static function html(string $before, string $after): string
    {
        $html = '';
        $length = 0;
        $parts = self::parts(self::words($before), self::words($after));
        $last = count($parts) - 1;

        foreach ($parts as $index => [$kind, $text]) {
            if ($length > self::LONGEST) {
                return $html . '…';
            }

            if ($kind === '=') {
                $text = self::shorten($text, $index > 0, $index < $last);
                $html .= Text::escape($text);
            } else {
                $text = mb_strlen($text) > self::LONGEST ? mb_substr($text, 0, self::LONGEST) . '…' : $text;
                $html .= $kind === '-' ? '<del>' . Text::escape($text) . '</del>' : '<ins>' . Text::escape($text) . '</ins>';
            }

            $length += mb_strlen($text);
        }

        return $html;
    }

    /**
     * Compare two lists of words
     *
     * @param list<string> $before
     * @param list<string> $after
     * @return list<array{0: string, 1: string}>
     */
    private static function parts(array $before, array $after): array
    {
        $start = 0;
        $most = min(count($before), count($after));

        while ($start < $most && $before[$start] === $after[$start]) {
            $start++;
        }

        $end = 0;

        while ($end < $most - $start && $before[count($before) - 1 - $end] === $after[count($after) - 1 - $end]) {
            $end++;
        }

        $old = array_slice($before, $start, count($before) - $start - $end);
        $new = array_slice($after, $start, count($after) - $start - $end);
        $middle = count($old) * count($new) > self::WORK
            ? [['-', implode('', $old)], ['+', implode('', $new)]]
            : self::compare($old, $new);

        $parts = [];

        foreach ([['=', implode('', array_slice($before, 0, $start))], ...$middle, ['=', $end === 0 ? '' : implode('', array_slice($before, -$end))]] as [$kind, $text]) {
            $previous = count($parts) - 1;

            if ($text !== '' && $previous >= 0 && $parts[$previous][0] === $kind) {
                $parts[$previous][1] .= $text;
            } elseif ($text !== '') {
                $parts[] = [$kind, $text];
            }
        }

        return self::join($parts);
    }

    /**
     * Put replaced words that stand side by side together
     *
     * @param list<array{0: string, 1: string}> $parts
     * @return list<array{0: string, 1: string}>
     */
    private static function join(array $parts): array
    {
        $joined = [];

        for ($index = 0; $index < count($parts); $index++) {
            [$removed, $added] = [$parts[$index][1], $parts[$index + 1][1] ?? ''];

            if (!self::isReplaced($parts, $index)) {
                $joined[] = $parts[$index];
                continue;
            }

            while (trim($parts[$index + 2][1] ?? '-') === '' && self::isReplaced($parts, $index + 3)) {
                $removed .= $parts[$index + 2][1] . $parts[$index + 3][1];
                $added .= $parts[$index + 2][1] . $parts[$index + 4][1];
                $index += 3;
            }

            array_push($joined, ['-', $removed], ['+', $added]);
            $index++;
        }

        return $joined;
    }

    /**
     * Determine if words were taken out at a place and others came instead
     *
     * @param list<array{0: string, 1: string}> $parts
     * @param int $index
     * @return bool
     */
    private static function isReplaced(array $parts, int $index): bool
    {
        return ($parts[$index][0] ?? '') === '-' && ($parts[$index + 1][0] ?? '') === '+';
    }

    /**
     * Find the longest run of words that two lists share, and what is different between them
     *
     * @param list<string> $old
     * @param list<string> $new
     * @return list<array{0: string, 1: string}>
     */
    private static function compare(array $old, array $new): array
    {
        $rows = count($old);
        $columns = count($new);
        $shared = array_fill(0, $rows + 1, null);
        $shared[$rows] = new \SplFixedArray($columns + 1);

        for ($row = $rows - 1; $row >= 0; $row--) {
            $line = new \SplFixedArray($columns + 1);

            for ($column = $columns - 1; $column >= 0; $column--) {
                $line[$column] = $old[$row] === $new[$column]
                    ? ($shared[$row + 1][$column + 1] ?? 0) + 1
                    : max($shared[$row + 1][$column] ?? 0, $line[$column + 1] ?? 0);
            }

            $shared[$row] = $line;
        }

        $parts = [];
        $removed = $added = '';
        $row = $column = 0;

        while ($row < $rows || $column < $columns) {
            if ($row < $rows && $column < $columns && $old[$row] === $new[$column]) {
                $parts = [...$parts, ['-', $removed], ['+', $added], ['=', $old[$row]]];
                $removed = $added = '';
                $row++;
                $column++;
            } elseif ($column >= $columns || ($row < $rows && ($shared[$row + 1][$column] ?? 0) >= ($shared[$row][$column + 1] ?? 0))) {
                $removed .= $old[$row++];
            } else {
                $added .= $new[$column++];
            }
        }

        return [...$parts, ['-', $removed], ['+', $added]];
    }

    /**
     * Split a text into words and what is between them
     *
     * @param string $text
     * @return list<string>
     */
    private static function words(string $text): array
    {
        return preg_split('/(\s+|[^\p{L}\p{N}\s])/u', mb_scrub($text, 'UTF-8'), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Keep only the words of an unchanged part that are beside a change
     *
     * @param string $text
     * @param bool $hasBefore
     * @param bool $hasAfter
     * @return string
     */
    private static function shorten(string $text, bool $hasBefore, bool $hasAfter): string
    {
        $kept = self::AROUND * ((int) $hasBefore + (int) $hasAfter);

        if (mb_strlen($text) <= $kept + 20) {
            return $text;
        }

        return ($hasBefore ? mb_substr($text, 0, self::AROUND) : '') . ' … ' . ($hasAfter ? mb_substr($text, -self::AROUND) : '');
    }
}
