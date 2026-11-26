<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Export;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Table\ArchitectTableDefinition;

/** Writes prepared export data to a stream, for the formats that are text: used by the streamed and the queued exporters alike. */
final class ExportWriter
{
    /** @param  resource  $out */
    public static function csv($out, ExportData $data): void
    {
        fputcsv($out, $data->headings());

        foreach ($data->lines() as $line) {
            fputcsv($out, array_map(fn (mixed $value): string => (string) $value, $line));
        }
    }

    /** @param  resource  $out */
    public static function html($out, ExportData $data, ArchitectTableDefinition $definition): void
    {
        $title = htmlspecialchars($definition->title ?? 'Export', ENT_QUOTES, 'UTF-8');
        $generatedAt = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s').' UTC';

        fwrite($out, '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">');
        fwrite($out, '<title>'.$title.'</title>');
        fwrite($out, '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
        fwrite($out, '<style>body{padding:1.5rem;font-family:system-ui,sans-serif}h1{font-size:1.4rem}.meta{color:#6c757d;font-size:.85rem;margin-bottom:1rem}@media print{a{color:#000;text-decoration:none}}</style>');
        fwrite($out, '</head><body>');
        fwrite($out, '<h1>'.$title.'</h1>');
        fwrite($out, '<div class="meta">Generated '.htmlspecialchars($generatedAt, ENT_QUOTES, 'UTF-8').'</div>');
        fwrite($out, '<table class="table table-striped table-bordered table-sm"><thead><tr>');

        foreach ($data->headings() as $heading) {
            fwrite($out, '<th>'.htmlspecialchars($heading, ENT_QUOTES, 'UTF-8').'</th>');
        }

        fwrite($out, '</tr></thead><tbody>');

        foreach ($data->lines() as $line) {
            fwrite($out, '<tr>');

            foreach ($line as $value) {
                fwrite($out, '<td>'.htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8').'</td>');
            }

            fwrite($out, '</tr>');
        }

        fwrite($out, '</tbody></table>');

        if ($data->written >= $data->maxRows) {
            fwrite($out, '<p class="text-muted small">Output truncated at '.$data->maxRows.' rows.</p>');
        }

        fwrite($out, '</body></html>');
    }

    /** A file name for an export: the table's title, the time, and the extension. */
    public static function filename(ArchitectTableDefinition $definition, string $extension): string
    {
        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($definition->pageTitle ?? $definition->title ?? 'export')) ?? 'export';
        $slug = trim($slug, '-');

        return ($slug === '' ? 'export' : $slug).'-'.CarbonImmutable::now('UTC')->format('Ymd-His').'.'.$extension;
    }
}
