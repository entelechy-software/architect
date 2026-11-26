<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Calendar;

use Carbon\CarbonImmutable;

/**
 * The date arithmetic behind the calendar views: which days a view shows, and where events sit in a day.
 * Pure functions, so they can be tested without a database.
 */
final class CalendarLayout
{
    /**
     * The days a month view shows: whole weeks from the one holding the 1st to the one holding the last day.
     *
     * @return list<CarbonImmutable>
     */
    public static function monthDays(CarbonImmutable $focus, int $weekStartsOn): array
    {
        $first = $focus->startOfMonth();
        $start = $first->startOfWeek($weekStartsOn)->startOfDay();
        $last = $focus->endOfMonth()->startOfDay();
        $weeks = (int) ceil((($start->diffInDays($last)) + 1) / 7);

        return self::days($start, $weeks * 7);
    }

    /** @return list<CarbonImmutable> */
    public static function weekDays(CarbonImmutable $focus, int $weekStartsOn): array
    {
        return self::days($focus->startOfWeek($weekStartsOn)->startOfDay(), 7);
    }

    /** @return list<CarbonImmutable> */
    public static function days(CarbonImmutable $start, int $count): array
    {
        $days = [];

        for ($i = 0; $i < $count; $i++) {
            $days[] = $start->addDays($i);
        }

        return $days;
    }

    /**
     * Places events that overlap in time side by side. Each event is given the lane it sits in and how many lanes its
     * group of overlapping events needs, so its width is 1 / lanes and its left edge is lane / lanes.
     *
     * @param  list<array{start: int, end: int}>  $events  Minutes from the start of the day.
     * @return list<array{lane: int, lanes: int}> In the same order as $events.
     */
    public static function lanes(array $events): array
    {
        $order = array_keys($events);
        usort($order, fn (int $a, int $b): int => [$events[$a]['start'], -$events[$a]['end'], $a] <=> [$events[$b]['start'], -$events[$b]['end'], $b]);

        /** @var array<int, array{lane: int, lanes: int}> $placed */
        $placed = [];
        /** @var list<int> $cluster */
        $cluster = [];
        $clusterEnd = null;
        $laneEnds = [];

        $close = function () use (&$cluster, &$laneEnds, &$placed): void {
            foreach ($cluster as $index) {
                $placed[$index]['lanes'] = max(1, count($laneEnds));
            }

            $cluster = [];
            $laneEnds = [];
        };

        foreach ($order as $index) {
            $event = $events[$index];

            if ($clusterEnd !== null && $event['start'] >= $clusterEnd) {
                $close();
                $clusterEnd = null;
            }

            $lane = null;

            foreach ($laneEnds as $candidate => $end) {
                if ($end <= $event['start']) {
                    $lane = $candidate;
                    break;
                }
            }

            $lane ??= count($laneEnds);
            $laneEnds[$lane] = $event['end'];
            $cluster[] = $index;
            $placed[$index] = ['lane' => $lane, 'lanes' => 1];
            $clusterEnd = max($clusterEnd ?? 0, $event['end']);
        }

        $close();
        ksort($placed);

        return array_values(array_map(fn (array $p): array => ['lane' => (int) ($p['lane'] ?? 0), 'lanes' => (int) $p['lanes']], $placed));
    }

    /**
     * Moves a date for a keyboard key in the month grid, or returns null if the key is not a movement.
     * Arrows move a day or a week, Home and End go to the start and end of the week, Page Up and Down a month
     * (a year with $shift).
     */
    public static function keyTarget(string $key, CarbonImmutable $date, int $weekStartsOn, bool $shift = false): ?CarbonImmutable
    {
        return match ($key) {
            'ArrowLeft' => $date->subDay(),
            'ArrowRight' => $date->addDay(),
            'ArrowUp' => $date->subWeek(),
            'ArrowDown' => $date->addWeek(),
            'Home' => $date->startOfWeek($weekStartsOn),
            'End' => $date->startOfWeek($weekStartsOn)->addDays(6),
            'PageUp' => $shift ? $date->subYearNoOverflow() : $date->subMonthNoOverflow(),
            'PageDown' => $shift ? $date->addYearNoOverflow() : $date->addMonthNoOverflow(),
            default => null,
        };
    }
}
