<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Export;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\QueryContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a self-contained HTML page with table styling of a
 * TableBuilder's current view. Useful for printing or saving a
 * human-readable snapshot.
 *
 * Mirrors CsvStreamExporter for context/permission/cap handling.
 */
final class HtmlExporter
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

        $response = new StreamedResponse(function () use ($data, $definition): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new \RuntimeException('HtmlExporter: failed to open php://output');
            }

            ExportWriter::html($out, $data, $definition);

            fclose($out);
        });

        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.ExportWriter::filename($definition, 'html').'"');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
