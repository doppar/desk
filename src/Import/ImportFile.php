<?php

namespace Doppar\Desk\Import;

use Closure;
use Doppar\Desk\Sheets\CsvWriter;
use Doppar\Desk\Sheets\SheetReader;
use Doppar\Desk\Support\Json;
use Doppar\Desk\Support\Words;
use InvalidArgumentException;
use Phaseolies\Support\Facades\Storage;

final class ImportFile
{
    private const DIRECTORY = 'desk-imports';

    private const LIFETIME = 86400;

    private const SAMPLES = 3;

    private const SHOWN = 50;

    /**
     * @param string $token
     * @param array<string, mixed> $state
     */
    private function __construct(private readonly string $token, private array $state) {}

    /**
     * Keep a file that somebody sent, in a form that can be read from any line
     *
     * @param string $path
     * @param string $owner
     * @param string $place
     * @return self
     * @throws InvalidArgumentException
     */
    public static function receive(string $path, string $owner, string $place): self
    {
        self::sweep();
        $token = bin2hex(random_bytes(16));
        $target = fopen(self::path($token, 'csv'), 'wb') ?: throw new \RuntimeException(Words::of('The file could not be stored.'));
        $headings = [];
        $samples = [];
        $rows = 0;

        try {
            foreach (SheetReader::rows($path) as $line => $cells) {
                if (implode('', array_map(trim(...), $cells)) === '') {
                    continue;
                }

                if ($headings === []) {
                    $headings = self::headings($cells);

                    continue;
                }

                $cells = array_slice(array_pad($cells, count($headings), ''), 0, count($headings));

                if ($rows++ < self::SAMPLES) {
                    $samples[] = array_map(static fn(string $cell): string => mb_substr(trim($cell), 0, 80), $cells);
                }

                if (fputcsv($target, [(string) $line, ...$cells], escape: '') === false) {
                    throw new \RuntimeException(Words::of('The file could not be stored.'));
                }
            }

            if ($rows === 0) {
                throw new InvalidArgumentException(Words::of('This file has no rows. The first line has to hold the names of the columns.'));
            }
        } catch (\Throwable $exception) {
            fclose($target);
            @unlink(self::path($token, 'csv'));

            throw $exception;
        }

        fclose($target);
        $file = new self($token, [
            'owner' => $owner, 'place' => $place, 'headings' => $headings, 'samples' => $samples, 'rows' => $rows,
            'map' => [], 'by' => '', ...self::blank(''),
        ]);
        file_put_contents(self::path($token, 'json'), Json::encode($file->state));

        return $file;
    }

    /**
     * Open a file that the same person sent for the same rows
     *
     * @param string $token
     * @param string $owner
     * @param string $place
     * @return self|null
     */
    public static function open(string $token, string $owner, string $place): ?self
    {
        if (preg_match('/^[0-9a-f]{32}$/D', $token) !== 1 || !is_file(self::path($token, 'json'))) {
            return null;
        }

        $state = self::state((string) file_get_contents(self::path($token, 'json')));

        return ($state['owner'] ?? null) === $owner && ($state['place'] ?? null) === $place ? new self($token, $state) : null;
    }

    /**
     * Describe the file for the browser
     *
     * @return array{token: string, rows: int, columns: list<array{name: string, samples: list<string>}>}
     */
    public function describe(): array
    {
        $columns = [];

        foreach ($this->state['headings'] as $index => $name) {
            $columns[] = ['name' => $name, 'samples' => array_values(array_filter(array_column($this->state['samples'], $index), static fn(string $cell): bool => $cell !== ''))];
        }

        return ['token' => $this->token, 'rows' => $this->state['rows'], 'columns' => $columns];
    }

    /**
     * Get the names of the columns
     *
     * @return list<string>
     */
    public function columns(): array
    {
        return $this->state['headings'];
    }

    /**
     * Get the column that each field is read from
     *
     * @return array<string, int>
     */
    public function map(): array
    {
        return $this->state['map'];
    }

    /**
     * Get the field that finds a row which is here already
     *
     * @return string
     */
    public function by(): string
    {
        return $this->state['by'];
    }

    /**
     * Start to check the lines
     *
     * @param array<string, int> $map
     * @param string $by
     * @return void
     */
    public function check(array $map, string $by): void
    {
        $this->locked(function () use ($map, $by): void {
            if ($this->state['step'] === 'run') {
                throw new InvalidArgumentException(Words::of('This file was imported already. Choose it again to import it once more.'));
            }

            $this->state = [...$this->state, ...self::blank('check'), 'map' => $map, 'by' => $by];
            file_put_contents(self::path($this->token, 'problems.csv'), '');
        });
    }

    /**
     * Start to save the lines, unless that has begun already
     *
     * @return void
     */
    public function run(): void
    {
        $this->locked(function (): void {
            if ($this->state['step'] === 'run') {
                return;
            }

            if ($this->state['step'] !== 'check' || !$this->state['finished']) {
                throw new InvalidArgumentException(Words::of('Check the file first.'));
            }

            $this->state = [...$this->state, ...self::blank('run')];
            file_put_contents(self::path($this->token, 'problems.csv'), '');
        });
    }

    /**
     * Go on from the last line, for a short while
     *
     * The position is written after every line that is saved, so no line is saved twice when a request is sent again.
     *
     * @param Closure(array<int, string>, bool): string $handle
     * @param float $seconds
     * @return array<string, mixed>
     */
    public function advance(Closure $handle, float $seconds = 2.0): array
    {
        return $this->locked(function (mixed $lock) use ($handle, $seconds): array {
            if ($this->state['step'] === '' || $this->state['finished']) {
                return $this->progress();
            }

            $source = fopen(self::path($this->token, 'csv'), 'rb');
            $problems = fopen(self::path($this->token, 'problems.csv'), 'cb');

            if ($source === false || $problems === false) {
                throw new InvalidArgumentException(Words::of('The file is gone. Choose it again.'));
            }

            fseek($source, $this->state['at']);
            ftruncate($problems, $this->state['size']);
            fseek($problems, $this->state['size']);
            $isRun = $this->state['step'] === 'run';
            $until = microtime(true) + $seconds;

            do {
                $cells = fgetcsv($source, escape: '');

                if ($cells === false) {
                    $this->state['finished'] = true;

                    break;
                }

                $line = (int) array_shift($cells);

                try {
                    $this->state[$handle(array_map(strval(...), $cells), $isRun)]++;
                } catch (InvalidLine $exception) {
                    $this->state['failed']++;
                    fputcsv($problems, [(string) $line, $exception->getMessage(), ...$cells], escape: '');
                    fflush($problems);
                    $this->state['size'] = (int) ftell($problems);

                    if (count($this->state['problems']) < self::SHOWN) {
                        $this->state['problems'][] = ['line' => $line, 'text' => $exception->getMessage()];
                    }
                }

                $this->state['at'] = (int) ftell($source);
                $this->state['done']++;

                if ($isRun) {
                    $this->store($lock);
                }
            } while (microtime(true) < $until);

            fclose($source);
            fclose($problems);

            if ($isRun && $this->state['finished']) {
                @unlink(self::path($this->token, 'csv'));
            }

            return $this->progress();
        });
    }

    /**
     * Write the lines that could not be imported, with the reason
     *
     * @param resource $stream
     * @return void
     */
    public function writeProblems(mixed $stream): void
    {
        $writer = new CsvWriter($stream);
        $writer->row([Words::of('Line'), Words::of('Problem'), ...$this->columns()]);
        $problems = @fopen(self::path($this->token, 'problems.csv'), 'rb');

        while ($problems !== false && ($cells = fgetcsv($problems, escape: '')) !== false) {
            $writer->row(array_map(strval(...), $cells));
        }

        $writer->finish();
    }

    /**
     * Describe how far the work is
     *
     * @return array<string, mixed>
     */
    private function progress(): array
    {
        return array_intersect_key($this->state, array_flip(['step', 'rows', 'done', 'added', 'updated', 'failed', 'finished', 'problems']));
    }

    /**
     * Get the state of work that has not begun
     *
     * @param string $step
     * @return array<string, mixed>
     */
    private static function blank(string $step): array
    {
        return ['step' => $step, 'at' => 0, 'size' => 0, 'done' => 0, 'added' => 0, 'updated' => 0, 'failed' => 0, 'finished' => false, 'problems' => []];
    }

    /**
     * Change the state while no other request can
     *
     * @param Closure $change
     * @return mixed
     */
    private function locked(Closure $change): mixed
    {
        $lock = @fopen(self::path($this->token, 'json'), 'r+b');

        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new InvalidArgumentException(Words::of('The file is gone. Choose it again.'));
        }

        try {
            $this->state = self::state((string) stream_get_contents($lock));
            $answer = $change($lock);
            $this->store($lock);

            return $answer;
        } finally {
            fclose($lock);
        }
    }

    /**
     * Write the state
     *
     * @param resource $lock
     * @return void
     */
    private function store(mixed $lock): void
    {
        $content = Json::encode($this->state);
        rewind($lock);

        if (fwrite($lock, $content) !== strlen($content)) {
            throw new \RuntimeException(Words::of('The progress could not be stored. The disk may be full.'));
        }

        ftruncate($lock, strlen($content));
        fflush($lock);
    }

    /**
     * Read the state
     *
     * @param string $content
     * @return array<string, mixed>
     */
    private static function state(string $content): array
    {
        $state = [];

        foreach (Json::decode($content) as $name => $value) {
            $state[(string) $name] = $value;
        }

        return $state;
    }

    /**
     * Name every column, also those without a title
     *
     * @param list<string> $cells
     * @return list<string>
     */
    private static function headings(array $cells): array
    {
        while ($cells !== [] && trim((string) end($cells)) === '') {
            array_pop($cells);
        }

        return array_map(
            static fn(string $cell, int $index): string => trim($cell) === '' ? Words::of('Column :number', ['number' => $index + 1]) : mb_substr(trim($cell), 0, 100),
            $cells,
            array_keys($cells)
        );
    }

    /**
     * Get the place of a file on the disk
     *
     * @param string $token
     * @param string $extension
     * @return string
     */
    private static function path(string $token, string $extension): string
    {
        $directory = Storage::disk('local')->storageBasePath() . '/' . self::DIRECTORY;

        if (!is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        return "{$directory}/{$token}.{$extension}";
    }

    /**
     * Remove the files of a day ago and older
     *
     * @return void
     */
    private static function sweep(): void
    {
        foreach (glob(dirname(self::path('x', 'csv')) . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - self::LIFETIME) {
                @unlink($file);
            }
        }
    }
}
