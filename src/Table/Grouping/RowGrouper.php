<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Grouping;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Stringable;

/**
 * Turns the rows of one page into groups: keeps each group's rows together, and works out its header (key, label, counts, summary).
 */
final class RowGrouper
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $optionLabels  Labels for the values of a select column (value => label).
     * @param  array<string, int>|null  $totals  Whole-dataset row count per group key, when the data model can say.
     * @return array{rows: list<array<string, mixed>>, headers: array<int, array{key: string, label: string, count: int, total: int|null, summary: string|null}>}
     *                                                                                                                                                            `headers` is keyed by the index (in the returned `rows`) of each group's first row.
     */
    public static function group(array $rows, TableGrouping $grouping, array $optionLabels = [], ?array $totals = null): array
    {
        $buckets = [];

        foreach ($rows as $row) {
            $key = self::keyFor($row, $grouping);
            $buckets[$key][] = $row;
        }

        $ordered = [];
        $headers = [];

        foreach ($buckets as $key => $bucket) {
            $key = (string) $key;
            $headers[count($ordered)] = [
                'key' => $key,
                'label' => self::labelFor($key, $bucket, $grouping, $optionLabels),
                'count' => count($bucket),
                'total' => $totals !== null && array_key_exists($key, $totals) ? $totals[$key] : null,
                'summary' => self::summaryFor($key, $bucket, $grouping),
            ];

            foreach ($bucket as $row) {
                $ordered[] = $row;
            }
        }

        return ['rows' => $ordered, 'headers' => $headers];
    }

    /**
     * The group key of a row: always a string; no value at all is the empty string.
     *
     * @param  array<string, mixed>  $row
     */
    public static function keyFor(array $row, TableGrouping $grouping): string
    {
        $value = $grouping->by instanceof \Closure ? ($grouping->by)($row) : data_get($row, $grouping->by);

        return self::stringify($value);
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof Stringable => (string) $value,
            default => (string) json_encode($value),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $bucket
     * @param  array<string, string>  $optionLabels
     */
    private static function labelFor(string $key, array $bucket, TableGrouping $grouping, array $optionLabels): string
    {
        if ($grouping->label !== null) {
            return self::stringify(($grouping->label)($key, new Collection($bucket)));
        }

        if ($key === '') {
            return (string) __('architect::architect.table_group_no_value');
        }

        return $optionLabels[$key] ?? $key;
    }

    /** @param  list<array<string, mixed>>  $bucket */
    private static function summaryFor(string $key, array $bucket, TableGrouping $grouping): ?string
    {
        if ($grouping->summary === null) {
            return null;
        }

        $summary = ($grouping->summary)(new Collection($bucket), $key);

        if ($summary === null || $summary === '') {
            return null;
        }

        return $summary instanceof Htmlable ? $summary->toHtml() : e(self::stringify($summary));
    }
}
