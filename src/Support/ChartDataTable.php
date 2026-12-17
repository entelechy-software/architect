<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Turns the data behind a chart into a table, so the same numbers are available without seeing or operating the graphic.
 *
 * Recognised shapes (the ones the chart scripts accept):
 *   donut         ['labels' => [...], 'series' => [numbers]]
 *   categorical   ['categories' => [...], 'series' => [['name' => …, 'data' => [numbers]]]]
 *   time series   ['series' => [['name' => …, 'data' => [[timestampMs, number], ...]]], 'granularity' => 'H'|'D'|'M'|'A']
 *   datasets      ['labels' => [...], 'datasets' => [['label' => …, 'data' => [numbers]]]]
 * Anything else gives null.
 */
final class ChartDataTable
{
    public const MAX_ROWS = 200;

    private const FORMATS = ['H' => 'Y-m-d H:i', 'D' => 'Y-m-d', 'M' => 'Y-m', 'A' => 'Y'];

    /**
     * @param  array<string, mixed>  $data
     * @return array{headers: list<string>, rows: list<list<string>>, series: int, points: int, truncated: bool}|null
     */
    public static function from(array $data, string $granularity = 'D'): ?array
    {
        $series = $data['series'] ?? null;
        $table = null;

        if (isset($data['labels'], $data['datasets']) && is_array($data['labels']) && is_array($data['datasets'])) {
            $table = self::columns(array_values($data['labels']), array_map(static fn (mixed $set): array => ['name' => (string) ($set['label'] ?? ''), 'data' => $set['data'] ?? []], array_values($data['datasets'])), '');
        } elseif (isset($data['labels']) && is_array($data['labels']) && is_array($series) && $series !== [] && self::allNumbers($series)) {
            $table = ['headers' => ['', ''], 'rows' => array_map(static fn (mixed $label, mixed $value): array => [self::text($label), self::text($value)], array_values($data['labels']), array_values($series)), 'series' => 1];
        } elseif (isset($data['categories']) && is_array($data['categories']) && is_array($series)) {
            $table = self::columns(array_values($data['categories']), array_map(static fn (mixed $one): array => ['name' => (string) ($one['name'] ?? $one['label'] ?? ''), 'data' => $one['data'] ?? []], array_values($series)), '');
        } elseif (is_array($series) && $series !== [] && is_array($series[array_key_first($series)] ?? null) && self::isTimeSeries($series)) {
            $table = self::timeSeries(array_values($series), self::FORMATS[$granularity] ?? self::FORMATS['D']);
        }

        if ($table === null || $table['rows'] === []) {
            return null;
        }

        $points = count($table['rows']);
        $truncated = $points > self::MAX_ROWS;

        return [
            'headers' => $table['headers'],
            'rows' => array_slice($table['rows'], 0, self::MAX_ROWS),
            'series' => $table['series'],
            'points' => $points,
            'truncated' => $truncated,
        ];
    }

    /**
     * @param  list<mixed>  $labels
     * @param  list<array{name: string, data: mixed}>  $series
     * @return array{headers: list<string>, rows: list<list<string>>, series: int}
     */
    private static function columns(array $labels, array $series, string $first): array
    {
        $rows = [];
        foreach ($labels as $index => $label) {
            $rows[] = [self::text($label), ...array_map(static fn (array $one): string => self::text(is_array($one['data']) ? ($one['data'][$index] ?? '') : ''), $series)];
        }

        return ['headers' => [$first, ...array_map(static fn (array $one): string => $one['name'], $series)], 'rows' => $rows, 'series' => count($series)];
    }

    /**
     * @param  list<array<string, mixed>>  $series
     * @return array{headers: list<string>, rows: list<list<string>>, series: int}
     */
    private static function timeSeries(array $series, string $format): array
    {
        $byTime = [];
        foreach ($series as $position => $one) {
            foreach ((is_array($one['data'] ?? null) ? $one['data'] : []) as $point) {
                if (is_array($point) && count($point) >= 2 && is_numeric($point[0])) {
                    $byTime[(int) $point[0]][$position] = $point[1];
                }
            }
        }
        ksort($byTime);

        $rows = [];
        foreach ($byTime as $timestamp => $values) {
            try {
                $label = Carbon::createFromTimestampMs($timestamp)->format($format);
            } catch (Throwable) {
                $label = (string) $timestamp;
            }
            $rows[] = [$label, ...array_map(static fn (int $position): string => self::text($values[$position] ?? ''), array_keys($series))];
        }

        return ['headers' => ['', ...array_map(static fn (array $one): string => (string) ($one['name'] ?? $one['label'] ?? ''), $series)], 'rows' => $rows, 'series' => count($series)];
    }

    /** @param  array<int|string, mixed>  $values */
    private static function allNumbers(array $values): bool
    {
        return array_filter($values, static fn (mixed $value): bool => ! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) === [];
    }

    /** @param  array<int|string, mixed>  $series */
    private static function isTimeSeries(array $series): bool
    {
        foreach ($series as $one) {
            if (! is_array($one) || ! is_array($one['data'] ?? null)) {
                return false;
            }
            if ($one['data'] === []) {
                continue;
            }
            $point = $one['data'][array_key_first($one['data'])];
            if (! (is_array($point) && count($point) >= 2)) {
                return false;
            }
        }

        return true;
    }

    private static function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
