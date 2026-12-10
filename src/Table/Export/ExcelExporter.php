<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Export;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\QueryContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Streams a true .xlsx export of a TableBuilder's current view.
 *
 * Mirrors CsvStreamExporter exactly (same QueryContext honouring, same
 * FieldVisibilityFilter, same MAX_ROWS / PAGE_SIZE) — only the output
 * format differs. Uses maatwebsite/excel under the hood.
 *
 * For very large exports (> a few thousand rows) consider routing to a
 * queued job; this exporter buffers all rows in memory.
 */
final class ExcelExporter
{
    public const MAX_ROWS = 5000;

    public const PAGE_SIZE = 500;

    /**
     * @param  array<int, int>|null  $selectedIds
     */
    public function stream(
        ArchitectTableDefinition $definition,
        QueryContext $context,
        ?array $selectedIds,
        ?Authenticatable $user,
    ): BinaryFileResponse {
        $data = new ExportData($definition, $context, $selectedIds, $user, self::MAX_ROWS);

        return Excel::download(self::sheet($data), ExportWriter::filename($definition, 'xlsx'), ExcelType::XLSX);
    }

    /** The export as a spreadsheet that reads its rows one at a time, so a large one is not held in memory. */
    public static function sheet(ExportData $data): FromGenerator&WithHeadings
    {
        return new class($data) implements FromGenerator, WithHeadings
        {
            public function __construct(private readonly ExportData $data) {}

            /** @phpstan-return list<string> */
            public function headings(): array
            {
                return $this->data->headings();
            }

            public function generator(): \Generator
            {
                return $this->data->lines();
            }
        };
    }
}
