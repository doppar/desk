<?php

namespace Doppar\Desk\Http;

use Doppar\Desk\Grid\GridQuery;
use Doppar\Desk\Sheets\CsvWriter;
use Doppar\Desk\Sheets\Exporter;
use Doppar\Desk\Sheets\XlsxWriter;
use Doppar\Desk\Support\Text;
use Doppar\Desk\Support\Words;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Response\Stream\StreamedResponse;
use Phaseolies\Support\Facades\Log;

class ExportController extends Controller
{
    /**
     * Send the rows of a grid as a file
     *
     * @param Request $request
     * @param string $resource
     * @param string $team
     * @return Response
     */
    public function store(Request $request, string $resource, string $team = ''): Response
    {
        $source = $this->resource($resource);
        $grid = $source->getGrid();

        if (!$grid->isExportable()) {
            abort(404, Words::of('Page not found.'));
        }

        if (!$this->access->allows($source, 'export')) {
            abort(403, Words::of('You do not have access to this page.'));
        }

        $query = new GridQuery($source, $grid, $this->sent($request, 'filter'));

        if (!$query->filter()->isValid()) {
            return $this->json(['message' => $query->filter()->problems[0]], 422);
        }

        $columns = $grid->getColumns();
        $chosen = [];

        foreach (explode(',', $this->sent($request, 'columns')) as $name) {
            $chosen += isset($columns[$name]) ? [$name => $columns[$name]] : [];
        }

        $sort = $this->sent($request, 'sort');
        $sort = ($columns[ltrim($sort, '-')] ?? null)?->isSortable() ? $sort : $grid->getSort();
        $picked = array_filter(explode(',', $this->sent($request, 'keys')), static fn(string $key): bool => $key !== '');
        $isExcel = $this->sent($request, 'format') === 'xlsx' && XlsxWriter::isAvailable();
        set_time_limit(0);
        $keys = $query->keys($sort, array_values(array_unique($picked)));
        $name = (Text::slug(Words::untranslated($source->label(...))) ?: 'rows') . '-' . date('Y-m-d') . ($isExcel ? '.xlsx' : '.csv');
        $safe = trim((string) preg_replace('/[^a-z0-9.\-]+/', '-', $name), '-');

        return new StreamedResponse(static function () use ($query, $chosen, $columns, $keys, $isExcel, $source): void {
            $stream = fopen('php://output', 'wb') ?: throw new \RuntimeException(Words::of('The file could not be sent.'));
            $writer = $isExcel ? new XlsxWriter($stream, $source->label()) : new CsvWriter($stream);

            try {
                (new Exporter($query, $chosen === [] ? $columns : $chosen))->write($writer, $keys);
            } catch (\Throwable $exception) {
                Log::error($exception->getMessage());

                if (!$writer instanceof CsvWriter) {
                    throw $exception;
                }

                $writer->row([Words::of('The export stopped here because of an error. This file is not complete.')]);
            }
        }, 200, [
            'Content-Type' => $isExcel ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$safe}\"; filename*=UTF-8''" . rawurlencode($name),
            'Cache-Control' => 'no-store, private',
            'X-Accel-Buffering' => 'no',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Get text that a form sent
     *
     * @param Request $request
     * @param string $name
     * @return string
     */
    private function sent(Request $request, string $name): string
    {
        $value = $request->request->all()[$name] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
