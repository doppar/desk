<?php

namespace Doppar\Desk\Sheets;

use DateTimeInterface;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use ZipArchive;

final class XlsxWriter implements SheetWriter
{
    private const ROWS = 1048576;

    private const LENGTH = 32767;

    private const HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const LINKS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @var list<string>
     */
    private array $files = [];

    /**
     * @var resource|null
     */
    private mixed $sheet = null;

    private int $count = 0;

    /**
     * @var list<mixed>|null
     */
    private ?array $titles = null;

    /**
     * @param resource $stream
     * @param string $name
     */
    public function __construct(private readonly mixed $stream, private readonly string $name) {}

    /**
     * Remove the files that were made on the way
     */
    public function __destruct()
    {
        array_map(static fn(string $file): bool => @unlink($file), $this->files);
    }

    /**
     * Determine if this server can make the file
     *
     * @return bool
     */
    public static function isAvailable(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * Add a row, of which the first one holds the titles
     *
     * @param list<mixed> $cells
     * @return void
     */
    public function row(array $cells): void
    {
        $isTitle = $this->titles === null;
        $this->titles ??= $cells;

        if ($this->sheet === null || $this->count >= self::ROWS) {
            $this->close();
            $this->open(count($cells));

            if (!$isTitle) {
                $this->write($this->titles, true);
            }
        }

        $this->write($cells, $isTitle);
    }

    /**
     * Send what is left of the file
     *
     * @return void
     */
    public function finish(): void
    {
        $this->close();
        $sheets = $this->files;
        $path = $this->file();
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException(Words::of('The Excel file could not be made.'));
        }

        foreach ($this->parts(count($sheets)) as $name => $content) {
            $zip->addFromString($name, self::HEAD . $content);
        }

        foreach ($sheets as $index => $file) {
            $zip->addFile($file, 'xl/worksheets/sheet' . ($index + 1) . '.xml');
        }

        if (!$zip->close()) {
            throw new \RuntimeException(Words::of('The Excel file could not be made.'));
        }

        $made = fopen($path, 'rb') ?: throw new \RuntimeException(Words::of('The Excel file could not be made.'));
        stream_copy_to_stream($made, $this->stream);
        fclose($made);
    }

    /**
     * Start a sheet
     *
     * @param int $columns
     * @return void
     */
    private function open(int $columns): void
    {
        $this->sheet = fopen($this->file(), 'wb') ?: throw new \RuntimeException(Words::of('The Excel file could not be made.'));
        $this->count = 0;
        fwrite($this->sheet, self::HEAD . '<worksheet xmlns="' . self::MAIN . '"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . "<cols><col min=\"1\" max=\"{$columns}\" width=\"20\" customWidth=\"1\"/></cols><sheetData>");
    }

    /**
     * End the sheet
     *
     * @return void
     */
    private function close(): void
    {
        if ($this->sheet !== null) {
            fwrite($this->sheet, '</sheetData></worksheet>');
            fclose($this->sheet);
            $this->sheet = null;
        }
    }

    /**
     * Write a row to the sheet
     *
     * @param list<mixed> $cells
     * @param bool $isTitle
     * @return void
     */
    private function write(array $cells, bool $isTitle): void
    {
        $xml = '';

        foreach ($cells as $value) {
            $xml .= $isTitle ? $this->text(Text::plain($value), ' s="1"') : $this->cell($value);
        }

        $this->count++;

        if ($this->sheet === null || fwrite($this->sheet, "<row>{$xml}</row>") === false) {
            throw new \RuntimeException(Words::of('The Excel file could not be made. The disk may be full.'));
        }
    }

    /**
     * Write a value, with numbers and dates that a spreadsheet can calculate with
     *
     * @param mixed $value
     * @return string
     */
    private function cell(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            $days = ($value->getTimestamp() + $value->getOffset()) / 86400 + 25569;

            return $days >= 61 ? '<c s="2"><v>' . sprintf('%.10F', $days) . '</v></c>' : $this->text(Text::plain($value));
        }

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            $digits = Text::plain($value);

            return strlen(trim((string) preg_replace('/\D|e.*$/i', '', $digits), '0')) > 15 ? $this->text($digits) : "<c><v>{$digits}</v></c>";
        }

        return $this->text(Text::plain($value));
    }

    /**
     * Write text
     *
     * @param string $text
     * @param string $style
     * @return string
     */
    private function text(string $text, string $style = ''): string
    {
        if ($text === '') {
            return "<c{$style}/>";
        }

        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_substr(mb_scrub($text, 'UTF-8'), 0, self::LENGTH));

        return "<c t=\"inlineStr\"{$style}><is><t xml:space=\"preserve\">" . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    }

    /**
     * Get the parts of the file around the sheets
     *
     * @param int $count
     * @return array<string, string>
     */
    private function parts(int $count): array
    {
        $title = trim(mb_substr((string) preg_replace('/[\[\]:*?\/\\\\\']+/', ' ', $this->name), 0, 25)) ?: 'Sheet';
        $title = htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $format = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        [$types, $sheets, $links] = ['', '', ''];

        foreach (range(1, $count) as $number) {
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$number}.xml\" ContentType=\"{$format}.worksheet+xml\"/>";
            $sheets .= '<sheet name="' . $title . ($number === 1 ? '' : " {$number}") . "\" sheetId=\"{$number}\" r:id=\"rId{$number}\"/>";
            $links .= "<Relationship Id=\"rId{$number}\" Type=\"" . self::LINKS . "/worksheet\" Target=\"worksheets/sheet{$number}.xml\"/>";
        }

        $style = $count + 1;

        return [
            '[Content_Types].xml' => "<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                . "<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$format}.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$format}.styles+xml\"/>{$types}</Types>",
            '_rels/.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"" . self::LINKS . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::LINKS . "\"><sheets>{$sheets}</sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$package}/relationships\">{$links}<Relationship Id=\"rId{$style}\" Type=\"" . self::LINKS . '/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="' . self::MAIN . '"><numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy\-mm\-dd\ hh:mm:ss"/></numFmts>'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders>'
                . '<cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf xfId="0"/><xf xfId="0" fontId="1" applyFont="1"/><xf xfId="0" numFmtId="164" applyNumberFormat="1"/></cellXfs></styleSheet>',
        ];
    }

    /**
     * Make a file that is removed again
     *
     * @return string
     */
    private function file(): string
    {
        return $this->files[] = tempnam(sys_get_temp_dir(), 'desk') ?: throw new \RuntimeException(Words::of('The Excel file could not be made.'));
    }
}
