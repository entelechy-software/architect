<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Interactive\Calendar\CalendarBuilder;
use Entelechy\Architect\Interactive\Livewire\CalendarView;
use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveEvent;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;
use stdClass;

class CalendarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('interactive_events', function ($table): void {
            $table->id();
            $table->string('name');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->date('day')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('status')->nullable();
            $table->timestamps();
        });

        $this->travelTo(CarbonImmutable::parse('2026-11-26 10:30:00'));
    }

    private function event(string $name, string $starts, ?string $ends = null, array $extra = []): InteractiveEvent
    {
        return InteractiveEvent::create(['name' => $name, 'starts_at' => $starts, 'ends_at' => $ends] + $extra);
    }

    private function calendar(): CalendarBuilder
    {
        return Architect::calendar(InteractiveEvent::class)->dateColumn('starts_at');
    }

    /** @return list<string> */
    private function titles(array $events): array
    {
        return array_column($events, 'title');
    }

    /** @return array<string, mixed> */
    private function dayCell(array $layout, string $date): array
    {
        foreach ($layout['weeks'] as $week) {
            foreach ($week as $day) {
                if ($day['date'] === $date) {
                    return $day;
                }
            }
        }

        $this->fail("No cell for {$date}");
    }

    public function test_it_needs_a_model_class_and_sane_arguments(): void
    {
        foreach ([
            fn () => Architect::calendar('Nope\\Missing'),
            fn () => Architect::calendar(stdClass::class),
            fn () => $this->calendar()->dateColumn('a b'),
            fn () => $this->calendar()->endColumn('x;y'),
            fn () => $this->calendar()->view('year'),
            fn () => $this->calendar()->views([]),
            fn () => $this->calendar()->views(['month', 'decade']),
            fn () => $this->calendar()->weekStartsOn(7),
            fn () => $this->calendar()->hours(18, 8),
            fn () => $this->calendar()->hours(-1, 5),
            fn () => $this->calendar()->hours(0, 25),
            fn () => $this->calendar()->defaultDuration(0),
            fn () => $this->calendar()->maxEventsPerDay(0),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }

        }
    }

    public function test_event_time_labels_use_the_application_locale_without_changing_event_dates(): void
    {
        app()->setLocale('fr');
        $this->event('Call', '2026-11-26 13:15:00', '2026-11-26 14:30:00');

        $event = $this->calendar()->endColumn('ends_at')->layout('day', CarbonImmutable::parse('2026-11-26'))['columns'][0]['timed'][0];

        $this->assertSame('13:15', $event['time']);
        $this->assertSame('13:15 – 14:30', $event['range']);
        $this->assertSame('2026-11-26 13:15:00', $event['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-26 14:30:00', $event['end']->format('Y-m-d H:i:s'));
    }

    public function test_event_time_labels_use_the_fallback_locale_when_active_locale_is_not_icu_supported(): void
    {
        config(['app.fallback_locale' => 'fr']);
        app()->setLocale('docs-example');
        $this->event('Call', '2026-11-26 13:15:00', '2026-11-26 14:30:00');

        $event = $this->calendar()->endColumn('ends_at')->layout('day', CarbonImmutable::parse('2026-11-26'))['columns'][0]['timed'][0];

        $this->assertSame('13:15', $event['time']);
        $this->assertSame('13:15 – 14:30', $event['range']);
        $this->assertSame('2026-11-26 13:15:00', $event['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-26 14:30:00', $event['end']->format('Y-m-d H:i:s'));
    }

    public function test_a_calendar_needs_a_date_column(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('dateColumn()');
        Architect::calendar(InteractiveEvent::class)->layout('month', CarbonImmutable::today());
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = $this->calendar();
        $configured = $base->view('week')->weekStartsOn(0)->name('appts');

        $this->assertSame('month', $base->getView());
        $this->assertSame(1, $base->getWeekStartsOn());
        $this->assertNull($base->getName());
        $this->assertSame('week', $configured->getView());
    }

    public function test_restricting_views_moves_the_opening_view_into_them(): void
    {
        $this->assertSame('week', $this->calendar()->views(['week', 'day'])->getView());
        $this->assertSame('day', $this->calendar()->views(['week', 'day'])->view('day')->getView());

        $this->expectException(LogicException::class);
        $this->calendar()->views(['week', 'day'])->view('month')->layout('week', CarbonImmutable::today());
    }

    public function test_the_month_layout_places_events_on_their_days(): void
    {
        $this->event('Dentist', '2026-11-26 09:00:00');
        $this->event('Lunch', '2026-11-26 12:00:00');
        $this->event('Gym', '2026-11-03 07:00:00');
        $this->event('Next year', '2027-11-26 09:00:00');

        $layout = $this->calendar()->layout('month', CarbonImmutable::parse('2026-11-26'));

        $this->assertSame('November 2026', $layout['title']);
        $this->assertSame(['Dentist', 'Lunch'], $this->titles($this->dayCell($layout, '2026-11-26')['events']));
        $this->assertSame(['Gym'], $this->titles($this->dayCell($layout, '2026-11-03')['events']));
        $this->assertSame([], $this->dayCell($layout, '2026-11-10')['events']);
        $this->assertTrue($this->dayCell($layout, '2026-11-26')['isToday']);
        $this->assertFalse($this->dayCell($layout, '2026-10-30')['inMonth']);
        $this->assertCount(7, $layout['weekdays']);
        $this->assertSame('Mon', $layout['weekdays'][0]['short']);
    }

    public function test_events_in_the_leading_and_trailing_days_of_the_grid_show_too(): void
    {
        $this->event('Late October', '2026-10-30 09:00:00');
        $this->event('Early December', '2026-12-02 09:00:00');

        $layout = $this->calendar()->layout('month', CarbonImmutable::parse('2026-11-15'));

        $this->assertSame(['Late October'], $this->titles($this->dayCell($layout, '2026-10-30')['events']));
        $this->assertSame(['Early December'], $this->titles($this->dayCell($layout, '2026-12-02')['events']));
    }

    public function test_a_cell_lists_a_limited_number_of_events_and_counts_the_rest(): void
    {
        foreach (range(1, 5) as $i) {
            $this->event("E{$i}", sprintf('2026-11-26 %02d:00:00', 8 + $i));
        }

        $cell = $this->dayCell($this->calendar()->maxEventsPerDay(2)->layout('month', CarbonImmutable::parse('2026-11-26')), '2026-11-26');

        $this->assertSame(['E1', 'E2'], $this->titles($cell['events']));
        $this->assertSame(3, $cell['more']);
    }

    public function test_a_multi_day_event_shows_on_every_day_it_covers(): void
    {
        $this->event('Conference', '2026-11-10 09:00:00', '2026-11-12 17:00:00');

        $layout = $this->calendar()->endColumn('ends_at')->layout('month', CarbonImmutable::parse('2026-11-15'));

        foreach (['2026-11-10', '2026-11-11', '2026-11-12'] as $day) {
            $this->assertSame(['Conference'], $this->titles($this->dayCell($layout, $day)['events']), $day);
        }

        $this->assertSame([], $this->dayCell($layout, '2026-11-13')['events']);
        $this->assertSame([], $this->dayCell($layout, '2026-11-09')['events']);
    }

    public function test_an_event_that_started_before_the_range_but_runs_into_it_is_found(): void
    {
        $this->event('Long trip', '2026-10-01 09:00:00', '2026-11-05 17:00:00');

        $layout = $this->calendar()->endColumn('ends_at')->layout('month', CarbonImmutable::parse('2026-11-15'));

        $this->assertSame(['Long trip'], $this->titles($this->dayCell($layout, '2026-11-04')['events']));
    }

    public function test_without_an_end_column_an_event_lasts_the_default_duration(): void
    {
        $this->event('Call', '2026-11-26 23:30:00');

        $day = $this->calendar()->defaultDuration(120)->layout('day', CarbonImmutable::parse('2026-11-26'));
        $next = $this->calendar()->defaultDuration(120)->layout('day', CarbonImmutable::parse('2026-11-27'));

        $this->assertSame(['Call'], $this->titles($day['columns'][0]['timed']));
        $this->assertSame(['Call'], $this->titles($next['columns'][0]['timed']), 'it runs past midnight into the next day');
    }

    public function test_the_week_layout_has_seven_columns_and_positions_events_in_the_grid(): void
    {
        $this->event('Standup', '2026-11-26 09:00:00', '2026-11-26 09:30:00');

        $layout = $this->calendar()->endColumn('ends_at')->layout('week', CarbonImmutable::parse('2026-11-26'));

        $this->assertSame('November 23 – 29, 2026', $layout['title']);
        $this->assertCount(7, $layout['columns']);
        $this->assertCount(24, $layout['hours']);
        $thursday = $layout['columns'][3];
        $this->assertSame('2026-11-26', $thursday['date']);
        $this->assertTrue($thursday['isToday']);
        $event = $thursday['timed'][0];
        $this->assertEqualsWithDelta(37.5, $event['top'], 0.01, '9:00 of 24 hours');
        $this->assertEqualsWithDelta(2.083, $event['height'], 0.01, '30 minutes of 24 hours');
        $this->assertSame([0, 1], [$event['lane'], $event['lanes']]);
    }

    public function test_visible_hours_crop_the_grid_and_count_what_falls_outside(): void
    {
        $this->event('Early', '2026-11-26 06:00:00', '2026-11-26 07:00:00');
        $this->event('Inside', '2026-11-26 09:00:00', '2026-11-26 10:00:00');

        $layout = $this->calendar()->endColumn('ends_at')->hours(8, 18)->layout('day', CarbonImmutable::parse('2026-11-26'));

        $this->assertCount(10, $layout['hours']);
        $this->assertSame(['Inside'], $this->titles($layout['columns'][0]['timed']));
        $this->assertSame(1, $layout['columns'][0]['outside']);
        $this->assertEqualsWithDelta(10.0, $layout['columns'][0]['timed'][0]['top'], 0.01, '1 hour into 10');
        $this->assertEqualsWithDelta(10.0, $layout['columns'][0]['timed'][0]['height'], 0.01);
    }

    public function test_overlapping_events_get_lanes(): void
    {
        $this->event('A', '2026-11-26 09:00:00', '2026-11-26 11:00:00');
        $this->event('B', '2026-11-26 10:00:00', '2026-11-26 12:00:00');

        $timed = $this->calendar()->endColumn('ends_at')->layout('day', CarbonImmutable::parse('2026-11-26'))['columns'][0]['timed'];

        $this->assertSame([[0, 2], [1, 2]], array_map(fn ($e) => [$e['lane'], $e['lanes']], $timed));
    }

    public function test_date_only_columns_are_all_day_events(): void
    {
        InteractiveEvent::create(['name' => 'Holiday', 'day' => '2026-11-26']);

        $layout = Architect::calendar(InteractiveEvent::class)->dateColumn('day')->layout('week', CarbonImmutable::parse('2026-11-26'));

        $this->assertSame(['Holiday'], $this->titles($layout['columns'][3]['allDay']));
        $this->assertSame([], $layout['columns'][3]['timed']);
    }

    public function test_all_day_can_be_an_attribute_or_a_closure_and_spans_to_the_end_date(): void
    {
        $this->event('Retreat', '2026-11-24 09:00:00', '2026-11-25 09:00:00', ['all_day' => true]);

        $byAttribute = $this->calendar()->endColumn('ends_at')->allDay('all_day')->layout('week', CarbonImmutable::parse('2026-11-26'));
        $byClosure = $this->calendar()->endColumn('ends_at')->allDay(fn ($e) => $e->all_day)->layout('week', CarbonImmutable::parse('2026-11-26'));

        foreach ([$byAttribute, $byClosure] as $layout) {
            $this->assertSame(['Retreat'], $this->titles($layout['columns'][1]['allDay']), 'Tuesday');
            $this->assertSame(['Retreat'], $this->titles($layout['columns'][2]['allDay']), 'Wednesday: the last day counts');
            $this->assertSame([], $layout['columns'][3]['allDay']);
        }
    }

    public function test_title_and_colour_come_from_attributes_or_closures_and_colours_are_validated(): void
    {
        $this->event('Plain', '2026-11-26 09:00:00', null, ['status' => 'danger']);
        $this->event('Hex', '2026-11-26 10:00:00', null, ['status' => '#7c3aed']);
        $this->event('Hostile', '2026-11-26 11:00:00', null, ['status' => 'red; background:url(x)']);
        $this->event('Unknown', '2026-11-26 12:00:00', null, ['status' => 'pink']);

        $cell = $this->dayCell($this->calendar()->eventTitle(fn ($e) => strtoupper($e->name))->eventColor('status')->maxEventsPerDay(10)->layout('month', CarbonImmutable::parse('2026-11-26')), '2026-11-26');

        $this->assertSame(['PLAIN', 'HEX', 'HOSTILE', 'UNKNOWN'], $this->titles($cell['events']));
        $this->assertSame(['danger', '#7c3aed', null, null], array_column($cell['events'], 'color'));
    }

    public function test_a_title_falls_back_to_the_key(): void
    {
        $record = $this->event('x', '2026-11-26 09:00:00');
        $record->forceFill(['name' => ''])->save();

        $cell = $this->dayCell($this->calendar()->layout('month', CarbonImmutable::parse('2026-11-26')), '2026-11-26');

        $this->assertSame([(string) $record->id], $this->titles($cell['events']));
    }

    public function test_scoping_applies_and_records_without_a_date_are_skipped(): void
    {
        $this->event('Mine', '2026-11-26 09:00:00', null, ['status' => 'mine']);
        $this->event('Theirs', '2026-11-26 10:00:00', null, ['status' => 'theirs']);
        InteractiveEvent::create(['name' => 'Undated']);

        $cell = $this->dayCell($this->calendar()->scoped(fn (Builder $q) => $q->where('status', 'mine'))->layout('month', CarbonImmutable::parse('2026-11-26')), '2026-11-26');

        $this->assertSame(['Mine'], $this->titles($cell['events']));
    }

    public function test_titles_follow_the_view_and_week_start(): void
    {
        $focus = CarbonImmutable::parse('2026-11-26');

        $this->assertSame('Thursday, November 26, 2026', $this->calendar()->layout('day', $focus)['title']);
        $this->assertSame('November 22 – 28, 2026', $this->calendar()->weekStartsOn(0)->layout('week', $focus)['title']);
        $this->assertSame('Nov 30 – Dec 6, 2026', $this->calendar()->layout('week', CarbonImmutable::parse('2026-12-02'))['title']);
        $this->assertSame('Dec 28, 2026 – Jan 3, 2027', $this->calendar()->layout('week', CarbonImmutable::parse('2026-12-30'))['title']);
    }

    public function test_previous_and_next_are_one_period_and_do_not_overflow_months(): void
    {
        $calendar = $this->calendar();
        $jan31 = CarbonImmutable::parse('2026-01-31');

        $this->assertSame('2026-02-28', $calendar->layout('month', $jan31)['next']);
        $this->assertSame('2025-12-31', $calendar->layout('month', $jan31)['prev']);
        $this->assertSame('2026-02-07', $calendar->layout('week', $jan31)['next']);
        $this->assertSame('2026-02-01', $calendar->layout('day', $jan31)['next']);
    }

    public function test_a_period_with_too_many_events_is_flagged(): void
    {
        $rows = [];
        for ($i = 0; $i < CalendarBuilder::MAX_EVENTS + 5; $i++) {
            $rows[] = ['name' => "E{$i}", 'starts_at' => '2026-11-26 09:00:00', 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            InteractiveEvent::insert($chunk);
        }

        $this->assertTrue($this->calendar()->layout('day', CarbonImmutable::parse('2026-11-26'))['truncated']);
        $this->assertFalse($this->calendar()->layout('day', CarbonImmutable::parse('2026-11-27'))['truncated']);
    }

    public function test_select_event_runs_the_callback_only_for_records_in_scope(): void
    {
        $mine = $this->event('Mine', '2026-11-26 09:00:00', null, ['status' => 'mine']);
        $theirs = $this->event('Theirs', '2026-11-26 10:00:00', null, ['status' => 'theirs']);
        $seen = [];

        $calendar = $this->calendar()
            ->scoped(fn (Builder $q) => $q->where('status', 'mine'))
            ->onEventClick(function ($event) use (&$seen) {
                $seen[] = $event->name;

                return 'opened';
            });

        $result = null;
        $this->assertTrue($calendar->selectEvent($mine->id, $result));
        $this->assertSame('opened', $result);
        $this->assertFalse($calendar->selectEvent($theirs->id));
        $this->assertFalse($calendar->selectEvent(99999));
        $this->assertSame(['Mine'], $seen);
    }

    public function test_the_payload_round_trips_closures(): void
    {
        $this->event('Dentist', '2026-11-26 09:00:00');
        $suffix = '!';

        $restored = CalendarBuilder::fromPayload($this->calendar()
            ->eventTitle(fn ($e) => $e->name.$suffix)
            ->scoped(fn (Builder $q) => $q->where('name', 'Dentist'))
            ->onEventClick(fn () => 'ok')
            ->onDateClick(fn () => 'date')
            ->views(['week', 'day'])
            ->weekStartsOn(0)
            ->hours(8, 18)
            ->toPayload());

        $this->assertSame(['week', 'day'], $restored->getViews());
        $this->assertSame([8, 18], $restored->getHours());
        $this->assertTrue($restored->hasDateHandler());
        $this->assertSame(['Dentist!'], $this->titles($restored->layout('week', CarbonImmutable::parse('2026-11-26'))['columns'][4]['timed']));
    }

    public function test_it_renders_an_accessible_month_grid(): void
    {
        $this->event('Dentist', '2026-11-26 09:00:00');

        $html = (string) $this->calendar()->ariaLabel('Appointments');

        $this->assertStringContainsString('role="grid"', $html);
        $this->assertStringContainsString('November 2026', $html);
        $this->assertSame(42, substr_count($html, 'role="gridcell"'));
        $this->assertSame(1, substr_count($html, 'aria-current="date"'));
        $this->assertSame(1, substr_count($html, 'tabindex="0"'), 'one day is the tab stop');
        $this->assertStringContainsString('Dentist, 9:00 AM – 10:00 AM', $html);
        $this->assertStringContainsString('Thursday, November 26, 2026, 1 event', $html);
        $this->assertStringContainsString('architectCalendar', $html);
        $this->assertStringContainsString('aria-pressed="true"', $html);
    }

    public function test_the_week_view_renders_columns_events_and_the_all_day_row(): void
    {
        $this->event('Standup', '2026-11-26 09:00:00', '2026-11-26 09:30:00');
        $this->event('Offsite', '2026-11-26 00:00:00', null, ['all_day' => true]);

        $html = (string) $this->calendar()->endColumn('ends_at')->allDay('all_day')->view('week');

        $this->assertSame(7, substr_count($html, 'class="arch-calendar__col"'));
        $this->assertStringContainsString('arch-calendar__event--timed', $html);
        $this->assertStringContainsString('arch-calendar__event--allday', $html);
        $this->assertStringContainsString('data-grid-minutes="1440"', $html);
        $this->assertStringContainsString('inset-inline-start: calc(0 / 1 * 100%)', $html);
    }

    public function test_a_single_view_has_no_switcher(): void
    {
        $this->assertStringNotContainsString('aria-pressed', (string) $this->calendar()->views(['month']));
    }

    public function test_titles_and_colours_are_escaped_in_the_markup(): void
    {
        $this->event('<script>alert(1)</script>', '2026-11-26 09:00:00', null, ['status' => '#abc']);
        $this->event('x" onmouseover="alert(1)', '2026-11-26 10:00:00');

        $html = (string) $this->calendar()->eventColor('status');

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('" onmouseover="', $html);
        $this->assertStringContainsString('--arch-cal-color: #abc', $html);
    }

    public function test_the_livewire_component_navigates(): void
    {
        $component = Livewire::test(CalendarView::class, ['payload' => $this->calendar()->toPayload()])
            ->assertSet('view', 'month')
            ->assertSet('date', '2026-11-26')
            ->assertSee('November 2026');

        $component->call('next')->assertSet('date', '2026-12-26')->assertSee('December 2026');
        $component->call('previous')->call('previous')->assertSet('date', '2026-10-26');
        $component->call('today')->assertSet('date', '2026-11-26');
        $component->call('setView', 'week')->assertSet('view', 'week')->call('next')->assertSet('date', '2026-12-03');
        $component->call('goTo', '2027-01-15', 'day')->assertSet('date', '2027-01-15')->assertSet('view', 'day');
    }

    public function test_the_livewire_component_ignores_bad_dates_and_views(): void
    {
        $component = Livewire::test(CalendarView::class, ['payload' => $this->calendar()->views(['month', 'week'])->toPayload()]);

        foreach (['2026-02-30', 'not a date', '2026-13-01', '0001-01-01', '9999-01-01', '2026-1-5', ''] as $bad) {
            $component->call('goTo', $bad)->assertSet('date', '2026-11-26');
        }

        $component->call('setView', 'day')->assertSet('view', 'month');
        $component->call('setView', 'galaxy')->assertSet('view', 'month');
    }

    public function test_a_client_set_view_outside_the_calendars_views_is_not_drawn(): void
    {
        $this->event('Dentist', '2026-11-26 09:00:00');

        Livewire::test(CalendarView::class, ['payload' => $this->calendar()->views(['month', 'week'])->toPayload()])
            ->set('view', 'day')
            ->assertSee('November 2026');
    }

    public function test_the_opening_view_and_date_are_used(): void
    {
        Livewire::test(CalendarView::class, ['payload' => $this->calendar()->view('week')->date('2027-03-10')->toPayload()])
            ->assertSet('view', 'week')
            ->assertSet('date', '2027-03-10')
            ->assertSee('March 8 – 14, 2027');
    }

    public function test_choosing_an_event_calls_back_redirects_and_reports(): void
    {
        $event = $this->event('Dentist', '2026-11-26 09:00:00');
        $payload = $this->calendar()->name('appts')->onEventClick(fn ($e) => redirect('/appointments/'.$e->id))->toPayload();

        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectEvent', (string) $event->id)
            ->assertReturned(true)
            ->assertDispatched('architect:calendar:event', id: (string) $event->id, name: 'appts')
            ->assertRedirect('/appointments/'.$event->id);
    }

    public function test_choosing_an_event_outside_the_scope_is_refused(): void
    {
        $event = $this->event('Theirs', '2026-11-26 09:00:00', null, ['status' => 'theirs']);
        $payload = $this->calendar()->scoped(fn (Builder $q) => $q->where('status', 'mine'))->onEventClick(fn () => redirect('/x'))->toPayload();

        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectEvent', (string) $event->id)
            ->assertReturned(false)
            ->assertNoRedirect()
            ->assertDispatched('architect:toast:show');
    }

    public function test_event_callbacks_can_refuse_with_a_message_or_as_unauthorised(): void
    {
        $event = $this->event('Dentist', '2026-11-26 09:00:00');

        Livewire::test(CalendarView::class, ['payload' => $this->calendar()->onEventClick(function () {
            throw ValidationException::withMessages(['x' => 'Cancelled.']);
        })->toPayload()])
            ->call('selectEvent', (string) $event->id)
            ->assertReturned(false)
            ->assertDispatched('architect:toast:show', fn (string $e, array $p): bool => $p['toast']['message'] === 'Cancelled.');

        Livewire::test(CalendarView::class, ['payload' => $this->calendar()->onEventClick(function () {
            throw new AuthorizationException;
        })->toPayload()])
            ->call('selectEvent', (string) $event->id)
            ->assertReturned(false)
            ->assertDispatched('architect:unauthorized');
    }

    public function test_choosing_a_date_without_a_callback_opens_that_day(): void
    {
        Livewire::test(CalendarView::class, ['payload' => $this->calendar()->toPayload()])
            ->call('selectDate', '2026-11-03')
            ->assertSet('view', 'day')
            ->assertSet('date', '2026-11-03');
    }

    public function test_choosing_a_date_with_a_callback_passes_the_day_or_the_slot(): void
    {
        // The closure is serialised into the payload, so it cannot report through a captured variable.
        Cache::forget('calendar-seen');
        $payload = $this->calendar()->name('appts')->onDateClick(function (CarbonImmutable $at) {
            Cache::put('calendar-seen', [...Cache::get('calendar-seen', []), $at->format('Y-m-d H:i')]);
        })->toPayload();

        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectDate', '2026-11-03')
            ->assertSet('view', 'month')
            ->assertDispatched('architect:calendar:date', date: '2026-11-03', name: 'appts')
            ->call('selectDate', '2026-11-03T09:30')
            ->assertDispatched('architect:calendar:date', date: '2026-11-03T09:30', name: 'appts')
            ->call('selectDate', 'garbage')
            ->call('selectDate', '2026-11-03T25:00');

        $this->assertSame(['2026-11-03 00:00', '2026-11-03 09:30'], Cache::get('calendar-seen'));
    }

    public function test_a_date_callback_can_redirect(): void
    {
        $payload = $this->calendar()->onDateClick(fn (CarbonImmutable $at) => redirect('/appointments/create?at='.$at->toDateString()))->toPayload();

        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectDate', '2026-11-03')
            ->assertRedirect('/appointments/create?at=2026-11-03');
    }

    public function test_the_payload_property_is_locked(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(CalendarView::class, ['payload' => $this->calendar()->toPayload()])->set('payload', 'x');
    }
}
