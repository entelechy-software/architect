@php
    /** @var \Entelechy\Architect\Interactive\Calendar\CalendarBuilder $calendar */
    /** @var array<string, mixed> $layout */
    /** @var list<string> $views */
    $view = $layout['view'];
    $viewLabels = ['month' => __('Month'), 'week' => __('Week'), 'day' => __('Day')];
    $eventStyle = fn (?string $color): string => $color !== null && str_starts_with($color, '#') ? '--arch-cal-color: '.$color.';' : '';
    $eventColor = fn (?string $color): ?string => $color !== null && ! str_starts_with($color, '#') ? $color : null;
@endphp
<div>
    @if ($calendar->getLiveRefresh())
        <div class="mb-2 flex justify-end">
            <x-architect::live-refresh-status :options="$calendar->getLiveRefresh()" name="calendar" />
        </div>
    @endif
<div class="arch-calendar"
     data-view="{{ $view }}"
     x-data="architectCalendar({
        weekStartsOn: @js($weekStartsOn),
        view: @js($view),
        onGoTo: (date) => $wire.goTo(date),
     })">
    <div class="arch-calendar__toolbar">
        <div class="arch-calendar__nav" role="group" aria-label="{{ __('Change period') }}">
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" data-size="sm" wire:click="previous" aria-label="{{ __('Previous') }}"><i class="fas fa-chevron-left arch-directional-icon" aria-hidden="true"></i></button>
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" data-size="sm" wire:click="today">{{ __('Today') }}</button>
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" data-size="sm" wire:click="next" aria-label="{{ __('Next') }}"><i class="fas fa-chevron-right arch-directional-icon" aria-hidden="true"></i></button>
        </div>
        <div class="arch-calendar__title" aria-live="polite" data-calendar-title>{{ $layout['title'] }}</div>
        @if (count($views) > 1)
            <div class="arch-calendar__views" role="group" aria-label="{{ __('Calendar view') }}">
                @foreach ($views as $option)
                    <button type="button" class="arch-button" data-variant="{{ $option === $view ? 'solid' : 'outline' }}" data-color="{{ $option === $view ? 'primary' : 'secondary' }}" data-size="sm" wire:click="setView('{{ $option }}')" aria-pressed="{{ $option === $view ? 'true' : 'false' }}">{{ $viewLabels[$option] }}</button>
                @endforeach
            </div>
        @endif
    </div>

    @if ($layout['truncated'])
        <p class="arch-calendar__notice" role="status">{{ __('Showing the first :count events in this period.', ['count' => \Entelechy\Architect\Interactive\Calendar\CalendarBuilder::MAX_EVENTS]) }}</p>
    @endif

    @if ($view === 'month')
        <div class="arch-calendar__month" role="grid" aria-label="{{ $layout['title'] }}" x-ref="grid">
            <div class="arch-calendar__weekdays" role="row">
                @foreach ($layout['weekdays'] as $weekday)
                    <span class="arch-calendar__weekday" role="columnheader" aria-label="{{ $weekday['long'] }}">{{ $weekday['short'] }}</span>
                @endforeach
            </div>
            @php($tabStop = collect($layout['weeks'])->flatten(1)->firstWhere('date', $layout['focus'])['date'] ?? collect($layout['weeks'])->flatten(1)->firstWhere('inMonth', true)['date'])
            @foreach ($layout['weeks'] as $week)
                <div class="arch-calendar__week" role="row" wire:key="arch-cal-week-{{ $week[0]['date'] }}">
                    @foreach ($week as $day)
                        <div class="arch-calendar__day"
                             role="gridcell"
                             wire:key="arch-cal-day-{{ $day['date'] }}"
                             data-date="{{ $day['date'] }}"
                             @if (! $day['inMonth']) data-outside="true" @endif
                             @if ($day['isToday']) data-today="true" aria-current="date" @endif
                             tabindex="{{ $day['date'] === $tabStop ? '0' : '-1' }}"
                             aria-label="{{ $day['label'] }}@if (count($day['events']) + $day['more'] > 0), {{ trans_choice(':count event|:count events', count($day['events']) + $day['more']) }}@endif"
                             wire:click="selectDate('{{ $day['date'] }}')">
                            <span class="arch-calendar__daynum" aria-hidden="true">{{ $day['day'] }}</span>
                            <div class="arch-calendar__events">
                                @foreach ($day['events'] as $event)
                                    <button type="button"
                                            class="arch-calendar__event"
                                            wire:key="arch-cal-event-{{ $day['date'] }}-{{ $event['id'] }}"
                                            @if ($eventColor($event['color'])) data-color="{{ $eventColor($event['color']) }}" @endif
                                            @if ($eventStyle($event['color'])) style="{{ $eventStyle($event['color']) }}" @endif
                                            data-event-id="{{ $event['id'] }}"
                                            aria-label="{{ $event['title'] }}, {{ $event['range'] }}"
                                            wire:click.stop="selectEvent('{{ $event['id'] }}')">
                                        @if ($event['time'] !== null)<span class="arch-calendar__event-time">{{ $event['time'] }}</span>@endif
                                        <span class="arch-calendar__event-title">{{ $event['title'] }}</span>
                                    </button>
                                @endforeach
                                @if ($day['more'] > 0)
                                    <button type="button" class="arch-calendar__more" wire:click.stop="goTo('{{ $day['date'] }}', 'day')">{{ __('+:count more', ['count' => $day['more']]) }}</button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        <div class="arch-calendar__scroll">
        <div class="arch-calendar__grid" style="--arch-cal-cols: {{ count($layout['columns']) }}; --arch-cal-hours: {{ count($layout['hours']) }};" x-ref="grid">
            <div class="arch-calendar__head">
                <div class="arch-calendar__corner"></div>
                @foreach ($layout['columns'] as $column)
                    <div class="arch-calendar__colhead" @if ($column['isToday']) data-today="true" @endif wire:key="arch-cal-head-{{ $column['date'] }}">
                        <span class="arch-calendar__colname">{{ $column['weekday'] }}</span>
                        <span class="arch-calendar__colday">{{ $column['day'] }}</span>
                        @foreach ($column['allDay'] as $event)
                            <button type="button"
                                    class="arch-calendar__event arch-calendar__event--allday"
                                    @if ($eventColor($event['color'])) data-color="{{ $eventColor($event['color']) }}" @endif
                                    @if ($eventStyle($event['color'])) style="{{ $eventStyle($event['color']) }}" @endif
                                    data-event-id="{{ $event['id'] }}"
                                    aria-label="{{ $event['title'] }}, {{ $event['range'] }}"
                                    wire:click.stop="selectEvent('{{ $event['id'] }}')">
                                <span class="arch-calendar__event-title">{{ $event['title'] }}</span>
                            </button>
                        @endforeach
                        @if ($column['outside'] > 0)
                            <span class="arch-calendar__outside">{{ __(':count outside these hours', ['count' => $column['outside']]) }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="arch-calendar__body">
                <div class="arch-calendar__gutter" aria-hidden="true">
                    @foreach ($layout['hours'] as $hour)
                        <div class="arch-calendar__hour">{{ $hour['label'] }}</div>
                    @endforeach
                </div>
                @foreach ($layout['columns'] as $column)
                    <div class="arch-calendar__col"
                         role="group"
                         aria-label="{{ $column['label'] }}"
                         wire:key="arch-cal-col-{{ $column['date'] }}"
                         data-date="{{ $column['date'] }}"
                         data-grid-start="{{ $layout['gridStart'] }}"
                         data-grid-minutes="{{ $layout['gridMinutes'] }}"
                         @if ($column['isToday']) data-today="true" @endif>
                        @foreach ($column['timed'] as $event)
                            <button type="button"
                                    class="arch-calendar__event arch-calendar__event--timed"
                                    wire:key="arch-cal-event-{{ $column['date'] }}-{{ $event['id'] }}"
                                    @if ($eventColor($event['color'])) data-color="{{ $eventColor($event['color']) }}" @endif
                                    style="top: {{ $event['top'] }}%; height: {{ $event['height'] }}%; inset-inline-start: calc({{ $event['lane'] }} / {{ $event['lanes'] }} * 100%); width: calc(100% / {{ $event['lanes'] }}); {{ $eventStyle($event['color']) }}"
                                    data-event-id="{{ $event['id'] }}"
                                    aria-label="{{ $event['title'] }}, {{ $event['range'] }}"
                                    wire:click.stop="selectEvent('{{ $event['id'] }}')">
                                <span class="arch-calendar__event-time">{{ $event['time'] }}</span>
                                <span class="arch-calendar__event-title">{{ $event['title'] }}</span>
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
        </div>
    @endif
</div>
</div>
