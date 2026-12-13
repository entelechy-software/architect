<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Interactive\Calendar\CalendarBuilder;
use Entelechy\Architect\Interactive\Calendar\CalendarEvent;
use Entelechy\Architect\Interactive\Livewire\CalendarView;
use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveEvent;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;
use Livewire\Livewire;

class CalendarEventSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        View::addNamespace('fixtures', dirname(__DIR__).'/Fixtures/views');
        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-26 10:30:00'));
    }

    /** A calendar fed by a closure that remembers which layers it was asked for. */
    private function source(): CalendarBuilder
    {
        return Architect::calendar()->layers([
            ['key' => 'finance', 'label' => 'Finance', 'color' => '#16a34a', 'icon' => 'wallet'],
            ['key' => 'rota', 'label' => 'Rota', 'color' => 'info', 'icon' => 'fa-regular fa-clock'],
            ['key' => 'trips', 'label' => 'Trips', 'visible' => false],
        ])->events(function (CarbonImmutable $from, CarbonImmutable $to, array $layers) {
            Cache::put('asked-layers', $layers);
            Cache::put('asked-range', [$from->toDateString(), $to->toDateString()]);

            $all = [
                ['id' => 'f1', 'title' => 'Rent', 'start' => '2026-11-26', 'all_day' => true, 'layer' => 'finance'],
                ['id' => 'r1', 'title' => 'Early shift', 'start' => '2026-11-26 07:00:00', 'end' => '2026-11-26 15:00:00', 'layer' => 'rota'],
                ['id' => 't1', 'title' => 'Lisbon', 'start' => '2026-11-28', 'all_day' => true, 'layer' => 'trips'],
                ['id' => 'x1', 'title' => 'Loose', 'start' => '2026-11-27 12:00:00', 'icon' => 'star'],
            ];

            return array_filter($all, fn (array $e): bool => ($e['layer'] ?? null) === null || in_array($e['layer'], $layers, true));
        });
    }

    /** @return array<string, array<string, mixed>> Month events by title. */
    private function monthEvents(CalendarBuilder $calendar, ?array $hidden = null): array
    {
        $events = [];
        $layout = $calendar->layout('month', CarbonImmutable::parse('2026-11-26'), $hidden);

        foreach ($layout['weeks'] as $week) {
            foreach ($week as $day) {
                foreach ($day['events'] as $event) {
                    $events[$event['title']] = $event;
                }
            }
        }

        return $events;
    }

    public function test_events_come_from_the_closure_with_layer_colour_and_icon_inherited(): void
    {
        $events = $this->monthEvents($this->source());

        $this->assertSame(['Rent', 'Early shift', 'Loose'], array_keys($events), 'the hidden-by-default trips layer is not asked for');
        $this->assertSame('#16a34a', $events['Rent']['color']);
        $this->assertSame('fas fa-wallet', $events['Rent']['icon']);
        $this->assertSame('info', $events['Early shift']['color']);
        $this->assertSame('fa-regular fa-clock', $events['Early shift']['icon']);
        $this->assertSame('fas fa-star', $events['Loose']['icon'], 'an event icon needs no layer');
        $this->assertNull($events['Rent']['time']);
        $this->assertSame('7:00 AM', $events['Early shift']['time']);
    }

    public function test_the_closure_is_told_the_range_and_only_the_shown_layers(): void
    {
        $this->monthEvents($this->source());
        $this->assertSame(['finance', 'rota'], Cache::get('asked-layers'));
        $this->assertSame(['2026-10-26', '2026-12-06'], Cache::get('asked-range'));

        $this->monthEvents($this->source(), ['rota']);
        $this->assertSame(['finance', 'trips'], Cache::get('asked-layers'));
    }

    public function test_a_closure_that_ignores_the_layers_is_still_filtered(): void
    {
        $calendar = Architect::calendar()
            ->layers([['key' => 'a', 'label' => 'A'], ['key' => 'b', 'label' => 'B']])
            ->events(fn () => [new CalendarEvent(1, 'In A', '2026-11-26 09:00:00', layer: 'a'), new CalendarEvent(2, 'In B', '2026-11-26 09:00:00', layer: 'b')]);

        $this->assertSame(['In B'], array_keys($this->monthEvents($calendar, ['a'])));
    }

    public function test_layers_are_listed_with_their_state(): void
    {
        $layout = $this->source()->layout('month', CarbonImmutable::parse('2026-11-26'));

        $this->assertSame(['finance' => false, 'rota' => false, 'trips' => true], array_column($layout['layers'], 'hidden', 'key'));
        $this->assertSame(['trips'], $this->source()->defaultHiddenLayers());
    }

    public function test_layers_can_be_built_by_a_closure_on_every_render(): void
    {
        $calendar = Architect::calendar()->layers(fn () => [['key' => 'one', 'label' => 'One']])->events(fn () => []);

        $this->assertSame(['one'], array_column($calendar->resolveLayers(), 'key'));
    }

    public function test_layers_are_validated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Architect::calendar()->layers([['key' => 'a b', 'label' => 'Bad']])->events(fn () => [])->resolveLayers();
    }

    public function test_duplicate_layer_keys_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Architect::calendar()->layers([['key' => 'a', 'label' => 'A'], ['key' => 'a', 'label' => 'Again']])->events(fn () => [])->resolveLayers();
    }

    public function test_an_event_array_needs_an_id_title_and_start(): void
    {
        $calendar = Architect::calendar()->events(fn () => [['title' => 'No id', 'start' => '2026-11-26']]);

        $this->expectException(InvalidArgumentException::class);
        $this->monthEvents($calendar);
    }

    public function test_unsafe_icons_and_colours_are_dropped(): void
    {
        $calendar = Architect::calendar()->events(fn () => [
            ['id' => 1, 'title' => 'Bad', 'start' => '2026-11-26 09:00:00', 'icon' => 'x" onclick="alert(1)', 'color' => 'red; background:url(x)'],
        ]);

        $event = $this->monthEvents($calendar)['Bad'];
        $this->assertNull($event['icon']);
        $this->assertNull($event['color']);
    }

    public function test_the_month_markup_shows_icon_title_then_a_time_only_for_timed_events(): void
    {
        $atEnd = $this->render($this->source()->eventTimePlacement('end'));

        $this->assertSame('end', $this->source()->eventTimePlacement('end')->getTimePlacement());
        $this->assertMatchesRegularExpression('/fa-wallet arch-calendar__event-icon" aria-hidden="true"><\/i> <span class="arch-calendar__event-title">Rent<\/span> <\/button>/', $atEnd, 'all-day: icon and title, no time');
        $this->assertMatchesRegularExpression('/<span class="arch-calendar__event-title">Early shift<\/span> <span class="arch-calendar__event-time">7:00 AM<\/span> <\/button>/', $atEnd);
        $this->assertMatchesRegularExpression('/<span class="arch-calendar__event-time">7:00 AM<\/span> <span class="arch-calendar__event-title">Early shift/', $this->render($this->source()));
    }

    public function test_times_can_be_written_in_a_chosen_format(): void
    {
        $events = $this->monthEvents($this->source()->timeFormat('H:i'));

        $this->assertSame('07:00', $events['Early shift']['time']);
        $this->assertSame('07:00 – 15:00', $events['Early shift']['range']);

        $grid = $this->source()->timeFormat('H:i')->layout('week', CarbonImmutable::parse('2026-11-26'));
        $this->assertSame('00:00', $grid['hours'][0]['label']);
        $this->assertSame('7:00 AM', $this->monthEvents($this->source())['Early shift']['time'], 'the locale format stays the default');
    }

    public function test_an_unsafe_time_format_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Architect::calendar()->timeFormat('H:i\\<script>');
    }

    public function test_the_time_placement_is_validated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Architect::calendar()->eventTimePlacement('middle');
    }

    public function test_the_layer_rail_toolbar_and_host_views_are_rendered(): void
    {
        $html = $this->render($this->source()
            ->toolbarView('fixtures::calendar-toolbar', ['label' => 'event'])
            ->layerViews('fixtures::calendar-layer-header', 'fixtures::calendar-layer-actions', ['label' => 'cal']));

        $this->assertStringContainsString('arch-calendar--with-layers', $html);
        $this->assertStringContainsString('New event', $html);
        $this->assertStringContainsString('Add calendar', $html);
        $this->assertStringContainsString('data-edit="finance"', $html);
        $this->assertStringContainsString('Edit Rota (cal)', $html);
        $this->assertMatchesRegularExpression('/data-layer="trips" data-hidden="true"/', $html);
        $this->assertStringNotContainsString('arch-calendar__layers', $this->render(Architect::calendar()->events(fn () => [])));
    }

    public function test_toggling_layers_hides_and_shows_them_and_ignores_unknown_keys(): void
    {
        Livewire::test(CalendarView::class, ['payload' => $this->source()->toPayload()])
            ->assertSet('hiddenLayers', ['trips'])
            ->assertSee('Rent')->assertSee('Early shift')->assertDontSee('Lisbon')
            ->call('toggleLayer', 'rota')
            ->assertSet('hiddenLayers', ['trips', 'rota'])
            ->assertDispatched('architect:calendar:layers', hidden: ['trips', 'rota'], name: null)
            ->assertDontSee('Early shift')
            ->call('toggleLayer', 'trips')
            ->assertSee('Lisbon')
            ->call('toggleLayer', 'nope')
            ->assertSet('hiddenLayers', ['rota'])
            ->call('setHiddenLayers', ['finance', 'bogus', 'finance'])
            ->assertSet('hiddenLayers', ['finance'])
            ->assertDontSee('Rent');
    }

    public function test_a_tampered_hidden_layer_list_is_ignored(): void
    {
        Livewire::test(CalendarView::class, ['payload' => $this->source()->toPayload()])
            ->set('hiddenLayers', ['rota', '<script>', 7])
            ->assertDontSee('Early shift')
            ->assertDontSee('<script>');
    }

    public function test_choosing_an_event_hands_the_callback_the_event_when_it_is_in_the_shown_period(): void
    {
        $payload = $this->source()->name('home')->onEventClick(function (CalendarEvent $event) {
            Cache::put('clicked', [$event->id, $event->title, $event->layer]);
        })->toPayload();

        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectEvent', 'r1')
            ->assertDispatched('architect:calendar:event', id: 'r1', name: 'home');
        $this->assertSame(['r1', 'Early shift', 'rota'], Cache::get('clicked'));

        Cache::forget('clicked');
        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectEvent', 't1')
            ->assertNotDispatched('architect:calendar:event')
            ->call('selectEvent', 'invented')
            ->assertNotDispatched('architect:calendar:event')
            ->call('next')
            ->call('selectEvent', 'r1')
            ->assertNotDispatched('architect:calendar:event');
        $this->assertNull(Cache::get('clicked'));
    }

    public function test_a_double_click_handler_runs_for_a_day_and_a_slot_and_a_single_click_does_not_navigate(): void
    {
        Cache::forget('double');
        $payload = $this->source()->name('home')->onDateDoubleClick(function (CarbonImmutable $at) {
            Cache::put('double', [...Cache::get('double', []), $at->format('Y-m-d H:i')]);
        })->toPayload();

        Livewire::test(CalendarView::class, ['payload' => $payload])
            ->call('selectDate', '2026-11-03')
            ->assertSet('view', 'month')
            ->assertSet('date', '2026-11-26')
            ->call('selectDateDouble', '2026-11-03')
            ->assertDispatched('architect:calendar:date-double', date: '2026-11-03', name: 'home')
            ->call('selectDateDouble', '2026-11-03T09:30')
            ->assertDispatched('architect:calendar:date-double', date: '2026-11-03T09:30', name: 'home')
            ->call('selectDateDouble', 'garbage');

        $this->assertSame(['2026-11-03 00:00', '2026-11-03 09:30'], Cache::get('double'));
    }

    public function test_a_double_click_without_a_handler_does_nothing_and_clicks_still_open_the_day(): void
    {
        Livewire::test(CalendarView::class, ['payload' => $this->source()->toPayload()])
            ->call('selectDateDouble', '2026-11-03')
            ->assertNotDispatched('architect:calendar:date-double')
            ->call('selectDate', '2026-11-03')
            ->assertSet('view', 'day');
    }

    public function test_the_markup_wires_the_double_click_on_days_and_keeps_events_out_of_it(): void
    {
        $html = $this->render($this->source()->onDateDoubleClick(fn (CarbonImmutable $at) => null));

        $this->assertStringContainsString('wire:dblclick="selectDateDouble(\'2026-11-26\')"', $html);
        $this->assertStringNotContainsString('wire:click="selectDate(', $html);
        $this->assertMatchesRegularExpression('/x-on:dblclick\.stop wire:click\.stop="selectEvent\(/', $html);
        $this->assertStringContainsString('wire:click="selectDate(', $this->render($this->source()));
        $this->assertStringNotContainsString('wire:dblclick', $this->render($this->source()));
    }

    public function test_the_day_height_and_timezone_are_validated_and_applied(): void
    {
        $this->assertStringContainsString('--arch-cal-day-min: 9rem;', $this->render($this->source()->dayMinHeight('9rem')));
        $this->assertStringNotContainsString('--arch-cal-day-min', $this->render($this->source()));

        $this->travelTo(CarbonImmutable::parse('2026-11-26 23:30:00', 'UTC'));
        $this->assertSame('2026-11-27', Architect::calendar()->timezone('Asia/Tokyo')->today()->toDateString());

        $this->expectException(InvalidArgumentException::class);
        Architect::calendar()->dayMinHeight('expression(alert(1))');
    }

    public function test_an_unknown_timezone_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Architect::calendar()->timezone('Mars/Olympus');
    }

    public function test_a_model_calendar_can_use_layers_and_icons_too(): void
    {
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
        InteractiveEvent::create(['name' => 'Paid', 'starts_at' => '2026-11-26 09:00:00', 'status' => 'finance']);
        InteractiveEvent::create(['name' => 'Shift', 'starts_at' => '2026-11-26 10:00:00', 'status' => 'rota']);

        $calendar = Architect::calendar(InteractiveEvent::class)->dateColumn('starts_at')
            ->layers([['key' => 'finance', 'label' => 'Finance', 'icon' => 'wallet'], ['key' => 'rota', 'label' => 'Rota']])
            ->eventLayer('status');

        $events = $this->monthEvents($calendar, ['rota']);
        $this->assertSame(['Paid'], array_keys($events));
        $this->assertSame('fas fa-wallet', $events['Paid']['icon']);
    }

    public function test_a_calendar_fed_by_events_survives_the_payload_round_trip(): void
    {
        $restored = CalendarBuilder::fromPayload($this->source()->toPayload());

        $this->assertNull($restored->getModel());
        $this->assertSame(['Rent', 'Early shift', 'Loose'], array_keys($this->monthEvents($restored)));
    }

    public function test_a_host_event_makes_the_calendar_read_its_events_again(): void
    {
        $calendar = Architect::calendar()->name('home')->events(fn () => Cache::get('feed', []));
        Cache::put('feed', []);

        $component = Livewire::test(CalendarView::class, ['payload' => $calendar->toPayload()])->assertDontSee('New thing');

        Cache::put('feed', [['id' => 1, 'title' => 'New thing', 'start' => '2026-11-26 09:00:00']]);

        $component->dispatch('architect:calendar:refresh', name: 'other')->assertDontSee('New thing');
        $component->dispatch('architect:calendar:refresh', name: 'home')->assertSee('New thing');
    }

    public function test_a_calendar_needs_a_source(): void
    {
        $this->expectException(\LogicException::class);
        Architect::calendar()->layout('month', CarbonImmutable::parse('2026-11-26'));
    }

    /** The component's HTML without Livewire's morph markers and extra whitespace, so markup order can be asserted. */
    private function render(CalendarBuilder $calendar): string
    {
        $html = Livewire::test(CalendarView::class, ['payload' => $calendar->toPayload()])->html();

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/<!--.*?-->/s', '', $html)));
    }
}
