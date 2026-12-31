<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Files\Uploads;
use Doppar\Desk\Import\Importer;
use Doppar\Desk\Import\ImportFile;
use Doppar\Desk\Resource;
use Doppar\Desk\Sheets\CsvWriter;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Doppar\Desk\Teams\Teams;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\JsonResponse;
use Phaseolies\Http\Response\Stream\StreamedResponse;
use Phaseolies\Support\File;

class ImportController extends Controller
{
    /**
     * Send an empty file with the right titles
     *
     * @param string $resource
     * @param string $team
     * @return Response
     */
    public function example(string $resource, string $team = ''): Response
    {
        $source = $this->importable($resource);
        $titles = [];

        foreach ((new Importer($source, $this->access))->fields() as $field) {
            $titles[] = $field->getLabel();
        }

        return $this->csv((Text::slug(Words::untranslated($source->label(...))) ?: 'rows') . '-example', static fn(mixed $stream) => (new CsvWriter($stream))->row($titles));
    }

    /**
     * Keep a file and describe its columns
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return JsonResponse
     */
    public function store(Request $request, string $resource, string $team = ''): JsonResponse
    {
        $source = $this->importable($resource);
        $file = $request->file('file');

        if (!$file instanceof File || !$file->isValid()) {
            return $this->json(['message' => Words::of('The file did not arrive. It may be too large for this server.')], 422);
        }

        if ($file->getClientOriginalSize() > Uploads::limit() * 1048576) {
            return $this->json(['message' => Words::of('Choose a file of at most :size.', ['size' => Words::of(':number MB', ['number' => Words::number(Uploads::limit())])])], 422);
        }

        return $this->attempt(function () use ($source, $file): array {
            set_time_limit(0);
            $importer = new Importer($source, $this->access);
            $kept = ImportFile::receive($file->getPathname(), (string) $this->access->userId(), app(Teams::class)->scoped($source->path()));

            return [
                ...$kept->describe(),
                'fields' => $importer->describe($kept->columns()),
                'ways' => array_map(static fn(string $name, string $label): array => ['value' => $name, 'label' => $label], array_keys($importer->ways()), $importer->ways()),
            ];
        });
    }

    /**
     * Check or save the next lines of a file
     *
     * @param Request $request
     * @param string $resource
     * @param string $token
     * @param string $team
     * @return JsonResponse
     */
    public function update(Request $request, string $resource, string $token, string $team = ''): JsonResponse
    {
        $source = $this->importable($resource);

        return $this->attempt(function () use ($request, $source, $token): array {
            $file = $this->open($source, $token);
            $importer = new Importer($source, $this->access);
            $input = $this->input($request);

            match ($input['begin'] ?? '') {
                'check' => $file->check(...$this->choices($importer, $file, $input)),
                'run' => $file->run(),
                default => null,
            };

            set_time_limit(0);

            return $file->advance(static fn(array $cells, bool $isSaved): string => $importer->handle($cells, $file->map(), $file->by(), $isSaved));
        });
    }

    /**
     * Send the lines that could not be imported
     *
     * @param string $resource
     * @param string $token
     * @param string $team
     * @return Response
     */
    public function problems(string $resource, string $token, string $team = ''): Response
    {
        $source = $this->importable($resource);
        $file = ImportFile::open($token, (string) $this->access->userId(), app(Teams::class)->scoped($source->path()))
            ?? throw HttpException::fromStatusCode(404, Words::of('Page not found.'));

        return $this->csv((Text::slug(Words::untranslated($source->label(...))) ?: 'rows') . '-problems', $file->writeProblems(...));
    }

    /**
     * Get a resource that the current user may import rows into
     *
     * @param string $slug
     * @return Resource
     */
    private function importable(string $slug): Resource
    {
        $source = $this->resource($slug);

        if (!Importer::isOffered($source, $this->access)) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        return $source;
    }

    /**
     * Find a file of the current user
     *
     * @param Resource $source
     * @param string $token
     * @return ImportFile
     */
    private function open(Resource $source, string $token): ImportFile
    {
        return ImportFile::open($token, (string) $this->access->userId(), app(Teams::class)->scoped($source->path()))
            ?? throw new \InvalidArgumentException(Words::of('The file is gone. Choose it again.'));
    }

    /**
     * Read which column fills which field, and how rows are found
     *
     * @param Importer $importer
     * @param ImportFile $file
     * @param array<string, mixed> $input
     * @return array{0: array<string, int>, 1: string}
     */
    private function choices(Importer $importer, ImportFile $file, array $input): array
    {
        $by = is_string($input['by'] ?? null) ? $input['by'] : '';
        $sent = is_array($input['map'] ?? null) ? $input['map'] : [];
        $fields = $importer->fields();
        $map = array_filter(
            $sent,
            static fn(mixed $column, string $name): bool => is_int($column) && isset($file->columns()[$column]) && (isset($fields[$name]) || ($name === Importer::KEY && $by === $name)),
            ARRAY_FILTER_USE_BOTH
        );

        if (!isset($importer->ways()[$by])) {
            throw new \InvalidArgumentException(Words::of('Choose what happens with rows that are here already.'));
        }

        if ($by !== '' && !isset($map[$by])) {
            throw new \InvalidArgumentException(Words::of('Choose the column that finds the rows to update.'));
        }

        if (array_diff_key($map, [Importer::KEY => true]) === []) {
            throw new \InvalidArgumentException(Words::of('Choose at least one column to import.'));
        }

        return [$map, $by];
    }

    /**
     * Answer with the result, or with what is wrong with the file
     *
     * @param \Closure(): array<string, mixed> $change
     * @return JsonResponse
     */
    private function attempt(\Closure $change): JsonResponse
    {
        try {
            return $this->json($change());
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['message' => $exception->getMessage()], 422);
        }
    }

    /**
     * Send a CSV file
     *
     * @param string $name
     * @param \Closure(mixed): mixed $write
     * @return Response
     */
    private function csv(string $name, \Closure $write): Response
    {
        return new StreamedResponse(static function () use ($write): void {
            $write(fopen('php://output', 'wb') ?: throw new \RuntimeException(Words::of('The file could not be sent.')));
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^a-z0-9\-]+/', '-', $name) . '.csv"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
