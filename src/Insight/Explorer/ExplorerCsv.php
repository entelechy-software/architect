<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the Explorer's current query as a CSV download.
 *
 * Cells that a spreadsheet would read as a formula (starting with `=`, `+`, `-`, `@`, a tab or a carriage return) get a
 * leading apostrophe so they open as text. Numbers in numeric columns and measures are left alone, so a negative total is
 * still a number.
 */
final class ExplorerCsv
{
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /** @param  array<array-key, mixed>  $state */
    public static function stream(ExplorerBuilder $builder, array $state, ?Authenticatable $user): StreamedResponse
    {
        $query = new ExplorerQuery($builder, $state, $user);

        $response = new StreamedResponse(function () use ($query): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                throw new \RuntimeException('Explorer export: failed to open php://output');
            }

            $first = true;

            foreach ($query->export() as $row) {
                fputcsv($out, $first ? array_map([self::class, 'safe'], $row) : array_map([self::class, 'safeCell'], $row), ',', '"', '');
                $first = false;
            }

            fclose($out);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.self::filename($builder).'"');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /** A header or text cell: always neutralised. */
    public static function safe(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], self::FORMULA_PREFIXES, true) ? "'".$cell : $cell;
    }

    /** A data cell: neutralised unless it is a plain number (a negative total must stay a number). */
    public static function safeCell(string $cell): string
    {
        return preg_match('/^-?[0-9]+(\.[0-9]+)?$/', $cell) === 1 ? $cell : self::safe($cell);
    }

    private static function filename(ExplorerBuilder $builder): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower($builder->getTitle())), '-');

        return ($slug !== '' ? $slug : 'explorer').'-'.CarbonImmutable::now('UTC')->format('Ymd-His').'.csv';
    }
}
