<?php

namespace Doppar\Desk\Sheets;

use Doppar\Desk\Support\Text;

final class CsvWriter implements SheetWriter
{
    /**
     * @param resource $stream
     */
    public function __construct(private readonly mixed $stream)
    {
        fwrite($stream, "\xEF\xBB\xBF");
    }

    /**
     * Add a row
     *
     * @param list<mixed> $cells
     * @return void
     */
    public function row(array $cells): void
    {
        fputcsv($this->stream, array_map(self::cell(...), $cells), escape: '');
    }

    /**
     * Send what is left of the file
     *
     * @return void
     */
    public function finish(): void
    {
        fflush($this->stream);
    }

    /**
     * Read a cell that was written by this class
     *
     * @param string $text
     * @return string
     */
    public static function read(string $text): string
    {
        return preg_match('/^\'[=+\-@\t\r]/', $text) === 1 ? substr($text, 1) : $text;
    }

    /**
     * Write a cell in a way that no spreadsheet runs it as a formula
     *
     * @param mixed $value
     * @return string
     */
    private static function cell(mixed $value): string
    {
        $text = Text::plain($value);

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 && !is_numeric($text) ? "'{$text}" : $text;
    }
}
