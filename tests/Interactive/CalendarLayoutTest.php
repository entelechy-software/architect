<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Interactive\Calendar\CalendarLayout;
use PHPUnit\Framework\TestCase;

class CalendarLayoutTest extends TestCase
{
    private function dates(array $days): array
    {
        return array_map(fn (CarbonImmutable $d): string => $d->toDateString(), $days);
    }

    public function test_a_month_is_whole_weeks_from_the_one_holding_the_first(): void
    {
        $days = $this->dates(CalendarLayout::monthDays(CarbonImmutable::parse('2026-11-15'), 1));

        $this->assertSame('2026-10-26', $days[0], 'Monday on or before 1 Nov');
        $this->assertSame('2026-12-06', $days[count($days) - 1]);
        $this->assertSame(0, count($days) % 7);
        $this->assertCount(42, $days);
    }

    public function test_the_first_day_of_the_week_changes_the_grid(): void
    {
        $sunday = $this->dates(CalendarLayout::monthDays(CarbonImmutable::parse('2026-11-15'), 0));

        $this->assertSame('2026-11-01', $sunday[0], '1 Nov 2026 is a Sunday');
        $this->assertCount(35, $sunday);
    }

    public function test_a_month_that_fits_four_weeks_is_four_weeks(): void
    {
        $days = CalendarLayout::monthDays(CarbonImmutable::parse('2026-02-10'), 0);

        $this->assertCount(28, $days);
        $this->assertSame('2026-02-01', $days[0]->toDateString());
    }

    public function test_a_week_starts_on_the_chosen_day(): void
    {
        $this->assertSame('2026-11-23', CalendarLayout::weekDays(CarbonImmutable::parse('2026-11-26'), 1)[0]->toDateString());
        $this->assertSame('2026-11-22', CalendarLayout::weekDays(CarbonImmutable::parse('2026-11-26'), 0)[0]->toDateString());
        $this->assertSame('2026-11-21', CalendarLayout::weekDays(CarbonImmutable::parse('2026-11-26'), 6)[0]->toDateString());
        $this->assertCount(7, CalendarLayout::weekDays(CarbonImmutable::parse('2026-11-26'), 1));
    }

    public function test_events_that_do_not_overlap_each_take_the_full_width(): void
    {
        $this->assertSame(
            [['lane' => 0, 'lanes' => 1], ['lane' => 0, 'lanes' => 1]],
            CalendarLayout::lanes([['start' => 540, 'end' => 600], ['start' => 600, 'end' => 660]]),
        );
    }

    public function test_overlapping_events_sit_side_by_side(): void
    {
        $lanes = CalendarLayout::lanes([['start' => 540, 'end' => 660], ['start' => 600, 'end' => 720]]);

        $this->assertSame([['lane' => 0, 'lanes' => 2], ['lane' => 1, 'lanes' => 2]], $lanes);
    }

    public function test_a_lane_is_reused_once_its_event_has_ended(): void
    {
        // A runs 9-12; B 9:30-10; C 10-11 fits under B's lane again.
        $lanes = CalendarLayout::lanes([['start' => 540, 'end' => 720], ['start' => 570, 'end' => 600], ['start' => 600, 'end' => 660]]);

        $this->assertSame([['lane' => 0, 'lanes' => 2], ['lane' => 1, 'lanes' => 2], ['lane' => 1, 'lanes' => 2]], $lanes);
    }

    public function test_separate_groups_get_their_own_lane_counts(): void
    {
        $lanes = CalendarLayout::lanes([['start' => 0, 'end' => 60], ['start' => 30, 'end' => 90], ['start' => 600, 'end' => 660]]);

        $this->assertSame(2, $lanes[0]['lanes']);
        $this->assertSame(['lane' => 0, 'lanes' => 1], $lanes[2]);
    }

    public function test_results_come_back_in_the_order_given(): void
    {
        $lanes = CalendarLayout::lanes([['start' => 600, 'end' => 700], ['start' => 540, 'end' => 660]]);

        $this->assertSame(['lane' => 1, 'lanes' => 2], $lanes[0]);
        $this->assertSame(['lane' => 0, 'lanes' => 2], $lanes[1]);
        $this->assertSame([], CalendarLayout::lanes([]));
    }

    public function test_keys_move_the_focused_day(): void
    {
        $d = CarbonImmutable::parse('2026-11-26');

        $this->assertSame('2026-11-25', CalendarLayout::keyTarget('ArrowLeft', $d, 1)->toDateString());
        $this->assertSame('2026-11-27', CalendarLayout::keyTarget('ArrowRight', $d, 1)->toDateString());
        $this->assertSame('2026-11-19', CalendarLayout::keyTarget('ArrowUp', $d, 1)->toDateString());
        $this->assertSame('2026-12-03', CalendarLayout::keyTarget('ArrowDown', $d, 1)->toDateString());
        $this->assertSame('2026-11-23', CalendarLayout::keyTarget('Home', $d, 1)->toDateString());
        $this->assertSame('2026-11-29', CalendarLayout::keyTarget('End', $d, 1)->toDateString());
        $this->assertSame('2026-10-26', CalendarLayout::keyTarget('PageUp', $d, 1)->toDateString());
        $this->assertSame('2027-11-26', CalendarLayout::keyTarget('PageDown', $d, 1, shift: true)->toDateString());
        $this->assertNull(CalendarLayout::keyTarget('Enter', $d, 1));
    }

    public function test_page_keys_do_not_overflow_short_months(): void
    {
        $this->assertSame('2026-02-28', CalendarLayout::keyTarget('PageDown', CarbonImmutable::parse('2026-01-31'), 1)->toDateString());
        $this->assertSame('2023-02-28', CalendarLayout::keyTarget('PageUp', CarbonImmutable::parse('2024-02-29'), 1, shift: true)->toDateString());
    }
}
