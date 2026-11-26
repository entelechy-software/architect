<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Export;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\QueryContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a CSV export of a TableBuilder's current view.
 *
 * Strategy:
 *   - Honour the QueryContext (search/filters/sort/scope/archived) so
 *     "what you see is what you export".
 *   - When $selectedIds is non-empty, post-filter rows to that set so
 *     the floating bulk action's "Export selected" only emits chosen
 *     rows; null/empty exports the entire visible page set.
 *   - Apply FieldVisibilityFilter::visibleColumns + stripRow so layer-4
 *     column visibility is preserved in the CSV.
 *   - Page through the data model 500 rows at a time; cap at MAX_ROWS
 *     to keep the CSV bounded — over-cap exports should go through a
 *     queued job (Phase 6 — left as a TODO here).
 *
 * Returns a Symfony StreamedResponse so Laravel can flush the file
 * download incrementally without buffering it in memory.
 */
final class CsvStreamExporter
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
    ): StreamedResponse {
        $data = new ExportData($definition, $context, $selectedIds, $user, self::MAX_ROWS);

        $response = new StreamedResponse(function () use ($data): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new \RuntimeException('CsvStreamExporter: failed to open php://output');
            }

            ExportWriter::csv($out, $data);

            fclose($out);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.ExportWriter::filename($definition, 'csv').'"');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
