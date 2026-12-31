<?php

namespace Doppar\Desk\Sheets;

use Doppar\Desk\Support\Words;
use Generator;
use InvalidArgumentException;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

final class SheetReader
{
    private const COLUMNS = 500;

    private const SHEET_SIZE = 1073741824;

    private const TEXT_SIZE = 33554432;

    private const LINKS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Read the rows of a CSV or Excel file, with the number of each line
     *
     * @param string $path
     * @return Generator<int, list<string>>
     * @throws InvalidArgumentException
     */
    public static function rows(string $path): Generator
    {
        $start = (string) file_get_contents($path, length: 4096);

        yield from match (true) {
            str_starts_with($start, "PK\x03\x04") => self::xlsx($path),
            str_starts_with($start, "\xD0\xCF\x11\xE0") => throw new InvalidArgumentException(Words::of('This is an old Excel file. Save it as .xlsx or CSV first.')),
            default => self::csv($path, $start),
        };
    }

    /**
     * Read the rows of a CSV file
     *
     * @param string $path
     * @param string $start
     * @return Generator<int, list<string>>
     */
    private static function csv(string $path, string $start): Generator
    {
        $wide = match (substr($start, 0, 2)) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };

        if ($wide === null && str_contains($start, "\0")) {
            throw new InvalidArgumentException(Words::of('Choose a CSV or Excel file.'));
        }

        $stream = $wide === null ? fopen($path, 'rb') : self::narrow($path, $wide);

        if ($stream === false) {
            throw new InvalidArgumentException(Words::of('This file could not be read.'));
        }

        if (fread($stream, 3) !== "\xEF\xBB\xBF") {
            rewind($stream);
        }

        $from = ftell($stream);
        $separator = self::separator((string) fgets($stream));
        fseek($stream, (int) $from);
        $line = 0;

        try {
            while (($cells = fgetcsv($stream, null, $separator, escape: '')) !== false) {
                yield ++$line => array_map(
                    static fn(?string $cell): string => CsvWriter::read(mb_check_encoding((string) $cell, 'UTF-8') ? (string) $cell : mb_convert_encoding((string) $cell, 'UTF-8', 'Windows-1252')),
                    array_slice($cells, 0, self::COLUMNS)
                );
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * Turn a file with two bytes for each character into UTF-8
     *
     * @param string $path
     * @param string $encoding
     * @return resource|false
     */
    private static function narrow(string $path, string $encoding): mixed
    {
        $source = fopen($path, 'rb');
        $target = tmpfile();

        if ($source === false || $target === false) {
            return false;
        }

        fseek($source, 2);
        $rest = '';

        while (!feof($source)) {
            $part = $rest . fread($source, 65536);
            $length = strlen($part) - strlen($part) % 2;
            $last = substr($part, $length - 2, 2);
            $high = ord($last[$encoding === 'UTF-16LE' ? 1 : 0] ?? "\0");
            $length -= $high >= 0xD8 && $high <= 0xDB && !feof($source) ? 2 : 0;
            $rest = substr($part, $length);
            fwrite($target, (string) mb_convert_encoding(substr($part, 0, $length), 'UTF-8', $encoding));
        }

        fclose($source);
        rewind($target);

        return $target;
    }

    /**
     * Find out what separates the cells
     *
     * @param string $line
     * @return string
     */
    private static function separator(string $line): string
    {
        $line = (string) preg_replace('/"(?:[^"]|"")*"/', '', $line);
        $counts = array_map(static fn(string $separator): int => substr_count($line, $separator), [',' => ',', ';' => ';', "\t" => "\t", '|' => '|']);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * Read the rows of the first sheet of an Excel file
     *
     * @param string $path
     * @return Generator<int, list<string>>
     */
    private static function xlsx(string $path): Generator
    {
        if (!class_exists(ZipArchive::class) || !class_exists(XMLReader::class)) {
            throw new InvalidArgumentException(Words::of('This server cannot read Excel files. Save the file as CSV first.'));
        }

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException(Words::of('This file could not be read. It may be damaged.'));
        }

        try {
            [$sheet, $is1904] = self::sheet($zip);
            $kinds = self::kinds($zip);
            self::limit($zip, $sheet, self::SHEET_SIZE);
            $texts = self::texts($zip, $path);
        } finally {
            $zip->close();
        }

        $reader = self::open($path, $sheet);
        $line = 0;
        $cells = [];
        $type = '';
        $kind = '';
        $column = -1;

        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row') {
                    yield $line => self::filled($cells);

                    continue;
                }

                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if ($reader->localName === 'row') {
                    $line = (int) $reader->getAttribute('r') ?: $line + 1;
                    $cells = [];
                    $column = -1;
                } elseif ($reader->localName === 'c') {
                    $column = self::column((string) $reader->getAttribute('r')) ?? $column + 1;
                    $type = (string) $reader->getAttribute('t');
                    $kind = $kinds[(int) $reader->getAttribute('s')] ?? '';
                } elseif ($column < self::COLUMNS && ($reader->localName === 'v' || ($reader->localName === 't' && $type === 'inlineStr'))) {
                    $text = $reader->readString();
                    $cells[$column] = ($cells[$column] ?? '') . match ($type) {
                        's' => $texts[(int) $text] ?? '',
                        'b' => $text === '1' ? 'Yes' : 'No',
                        'e' => '',
                        'str', 'inlineStr', 'd' => $text,
                        default => self::number($text, $kind, $is1904),
                    };
                }
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Find the first sheet, and whether its dates count from 1904
     *
     * @param ZipArchive $zip
     * @return array{0: string, 1: bool}
     */
    private static function sheet(ZipArchive $zip): array
    {
        $book = self::part($zip, 'xl/workbook.xml');
        $links = self::part($zip, 'xl/_rels/workbook.xml.rels');
        $sheet = $book?->sheets->sheet[0] ?? null;

        if ($book === null || $sheet === null) {
            throw new InvalidArgumentException(Words::of('This file has no sheet to read.'));
        }

        $id = (string) ($sheet->attributes(self::LINKS)['id'] ?? '');
        $path = 'worksheets/sheet1.xml';

        foreach ($links->Relationship ?? [] as $link) {
            if ((string) $link['Id'] === $id) {
                $path = (string) $link['Target'];
            }
        }

        return [
            str_starts_with($path, '/') ? ltrim($path, '/') : "xl/{$path}",
            in_array((string) ($book->workbookPr['date1904'] ?? ''), ['1', 'true'], true),
        ];
    }

    /**
     * Find out which styles show a date or a time
     *
     * @param ZipArchive $zip
     * @return list<string>
     */
    private static function kinds(ZipArchive $zip): array
    {
        $styles = self::part($zip, 'xl/styles.xml');
        $codes = [];
        $kinds = [];

        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $codes[(int) $format['numFmtId']] = (string) preg_replace('/"[^"]*"|\\\\.|\[(?!h|m|s)[^\]]*\]/i', '', (string) $format['formatCode']);
        }

        foreach ($styles->cellXfs->xf ?? [] as $style) {
            $id = (int) $style['numFmtId'];
            $code = $codes[$id] ?? null;
            $kinds[] = match (true) {
                $code !== null => preg_match('/[yd]/i', $code) === 1 ? 'date' : (preg_match('/[hs]/i', $code) === 1 ? 'time' : (preg_match('/m/i', $code) === 1 ? 'date' : '')),
                in_array($id, [18, 19, 20, 21, 45, 46, 47], true) => 'time',
                ($id >= 14 && $id <= 22) || ($id >= 27 && $id <= 36) || ($id >= 50 && $id <= 58) => 'date',
                default => '',
            };
        }

        return $kinds;
    }

    /**
     * Get the texts that the cells point at
     *
     * @param ZipArchive $zip
     * @param string $path
     * @return list<string>
     */
    private static function texts(ZipArchive $zip, string $path): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        self::limit($zip, 'xl/sharedStrings.xml', self::TEXT_SIZE);
        $reader = self::open($path, 'xl/sharedStrings.xml');
        $texts = [];
        $isSound = false;

        while ($reader->read()) {
            if ($reader->localName === 'rPh') {
                $isSound = $reader->nodeType === XMLReader::ELEMENT && !$reader->isEmptyElement;
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $texts[] = '';
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't' && !$isSound && $texts !== []) {
                $texts[array_key_last($texts)] .= $reader->readString();
            }
        }

        $reader->close();

        return $texts;
    }

    /**
     * Write a number the way a person would
     *
     * @param string $text
     * @param string $kind
     * @param bool $is1904
     * @return string
     */
    private static function number(string $text, string $kind, bool $is1904): string
    {
        if (!is_numeric($text)) {
            return $text;
        }

        $number = (float) $text;

        if ($kind !== '' && $number >= 0 && $number < 2958466) {
            $seconds = (int) round(($number + ($is1904 ? 1462 : 0) - 25569) * 86400);

            return gmdate(match (true) {
                $kind === 'time' && $number < 1 => $seconds % 60 === 0 ? 'H:i' : 'H:i:s',
                $seconds % 86400 === 0 => 'Y-m-d',
                default => 'Y-m-d H:i:s',
            }, $seconds);
        }

        if (preg_match('/^-?\d+$/', $text) === 1) {
            return $text;
        }

        $short = sprintf('%.15G', $number);

        return str_contains($short, 'E') ? rtrim(rtrim(number_format($number, 10, '.', ''), '0'), '.') : $short;
    }

    /**
     * Get the place of a column from a reference such as BC12
     *
     * @param string $reference
     * @return int|null
     */
    private static function column(string $reference): ?int
    {
        if (preg_match('/^([A-Z]{1,3})\d+$/', $reference, $match) !== 1) {
            return null;
        }

        return array_reduce(str_split($match[1]), static fn(int $sum, string $letter): int => $sum * 26 + ord($letter) - 64, 0) - 1;
    }

    /**
     * Fill the cells that a sheet leaves out
     *
     * @param array<int, string> $cells
     * @return list<string>
     */
    private static function filled(array $cells): array
    {
        return $cells === [] ? [] : array_values(array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells));
    }

    /**
     * Read a small part of the file
     *
     * @param ZipArchive $zip
     * @param string $name
     * @return SimpleXMLElement|null
     */
    private static function part(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        self::limit($zip, $name, self::TEXT_SIZE);
        $content = $zip->getFromName($name);

        return $content === false ? null : (@simplexml_load_string($content, options: LIBXML_NONET) ?: null);
    }

    /**
     * Refuse a part that becomes too large when it is unpacked
     *
     * @param ZipArchive $zip
     * @param string $name
     * @param int $size
     * @return void
     */
    private static function limit(ZipArchive $zip, string $name, int $size): void
    {
        if (($zip->statName($name)['size'] ?? 0) > $size) {
            throw new InvalidArgumentException(Words::of('This Excel file is too large. Save it as CSV first.'));
        }
    }

    /**
     * Open a part of the file to read it piece by piece
     *
     * @param string $path
     * @param string $name
     * @return XMLReader
     */
    private static function open(string $path, string $name): XMLReader
    {
        $reader = new XMLReader();

        if (!@$reader->open("zip://{$path}#{$name}", null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new InvalidArgumentException(Words::of('This file could not be read. It may be damaged.'));
        }

        return $reader;
    }
}
