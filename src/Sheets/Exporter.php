<?php

namespace Doppar\Desk\Sheets;

use Doppar\Desk\Grid\Columns\Column;
use Doppar\Desk\Grid\GridQuery;

final class Exporter
{
    private const SIZE = 500;

    /**
     * @param GridQuery $query
     * @param array<string, Column> $columns
     */
    public function __construct(
        private readonly GridQuery $query,
        private readonly array $columns,
    ) {}

    /**
     * Write the titles and the rows with these keys, in the same order
     *
     * @param SheetWriter $writer
     * @param list<int|string> $keys
     * @return void
     */
    public function write(SheetWriter $writer, array $keys): void
    {
        $columns = array_values($this->columns);
        $writer->row(array_map(static fn(Column $column): string => $column->getLabel(), $columns));

        for ($place = 0; $place < count($keys); $place += self::SIZE) {
            foreach ($this->query->records(array_slice($keys, $place, self::SIZE), $columns) as $record) {
                $writer->row(array_map(static fn(Column $column): mixed => $column->export($record), $columns));
            }
        }

        $writer->finish();
    }
}
