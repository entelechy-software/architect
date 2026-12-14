@props([
    'label', 'name', 'mode' => 'single', 'value' => null, 'min' => null, 'max' => null, 'disabled' => [], 'disabledWeekdays' => [],
    'weekStartsOn' => 1, 'locale' => null, 'timezone' => null, 'dropdowns' => false, 'clearable' => false,
])
@php
    use Entelechy\Architect\Elemental\DateCalendarOptions as Options;

    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A date calendar requires a non-empty accessible label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A date calendar requires a field name of letters, digits, dots, hyphens and underscores, starting with a letter.');
    }
    $mode = \Entelechy\Architect\Support\Style\LayoutOptions::choice('mode', $mode, Options::MODES);
    if (! is_int($weekStartsOn) || $weekStartsOn < 0 || $weekStartsOn > 6) {
        throw new \InvalidArgumentException('A date calendar week start must be an integer from 0 (Sunday) to 6 (Saturday).');
    }
    foreach (['dropdowns' => $dropdowns, 'clearable' => $clearable] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A date calendar {$__option} option must be true or false.");
        }
    }
    $min = $min === null ? null : Options::date($min, 'minimum');
    $max = $max === null ? null : Options::date($max, 'maximum');
    if ($min !== null && $max !== null && $min > $max) {
        throw new \InvalidArgumentException('A date calendar minimum cannot be after its maximum.');
    }
    $__options = [
        'mode' => $mode,
        'value' => Options::value($value, $mode),
        'min' => $min,
        'max' => $max,
        'disabled' => Options::dates($disabled, 'disabled date'),
        'disabledWeekdays' => Options::weekdays($disabledWeekdays),
        'weekStartsOn' => $weekStartsOn,
        'locale' => Options::locale($locale),
        'timeZone' => Options::timezone($timezone),
        'name' => $name,
        'labels' => [
            'selectedCount' => __('architect::architect.date_calendar_selected_count'),
            'rangeStarted' => __('architect::architect.date_calendar_range_started'),
            'rangeSelected' => __('architect::architect.date_calendar_range_selected'),
            'cleared' => __('architect::architect.date_calendar_cleared'),
        ],
    ];
@endphp
{{-- Dispatches architect:date-calendar:change { name, mode, value } on every choice, and keeps hidden inputs named after `name`
     (name; name[start] and name[end]; name[]) so it posts with a plain form. The grid is Gregorian; the locale changes names and numerals only. --}}
<div {{ $attributes->class(['arch-date-calendar']) }} role="group" aria-label="{{ $label }}" data-mode="{{ $mode }}" wire:ignore
     x-data="architectDateCalendar(@js($__options))">
    <div class="arch-date-calendar__header">
        <button type="button" class="arch-date-calendar__nav" x-on:click="goToMonth(-1)" aria-label="{{ __('architect::architect.date_calendar_previous_month') }}"><i class="fas fa-chevron-left arch-directional-icon" aria-hidden="true"></i></button>
        <div class="arch-date-calendar__caption">
            @if ($dropdowns)
                <select class="arch-date-calendar__select" aria-label="{{ __('architect::architect.date_calendar_month') }}" x-on:change="setView(viewYear, Number($event.target.value))">
                    <template x-for="(month, index) in monthNames" :key="index"><option x-bind:value="index" x-bind:selected="index === viewMonth" x-text="month"></option></template>
                </select>
                <select class="arch-date-calendar__select" aria-label="{{ __('architect::architect.date_calendar_year') }}" x-on:change="setView(Number($event.target.value), viewMonth)">
                    <template x-for="year in years" :key="year"><option x-bind:value="year" x-bind:selected="year === viewYear" x-text="numeral(year)"></option></template>
                </select>
            @else
                <span class="arch-date-calendar__title" x-text="monthLabel"></span>
            @endif
        </div>
        <button type="button" class="arch-date-calendar__nav" x-on:click="goToMonth(1)" aria-label="{{ __('architect::architect.date_calendar_next_month') }}"><i class="fas fa-chevron-right arch-directional-icon" aria-hidden="true"></i></button>
    </div>
    <table class="arch-date-calendar__grid" role="grid" x-bind:aria-label="monthLabel" x-on:mouseleave="preview = null">
        <thead>
            <tr><template x-for="weekday in weekdays" :key="weekday.long"><th scope="col" x-bind:abbr="weekday.long" x-text="weekday.short"></th></template></tr>
        </thead>
        <tbody>
            <template x-for="(week, index) in weeks" :key="index">
                <tr>
                    <template x-for="day in week" :key="day.iso">
                        <td role="gridcell" x-bind:aria-selected="(state(day.iso).selected || state(day.iso).between) ? 'true' : 'false'">
                            <button type="button" class="arch-date-calendar__day"
                                    x-bind:data-date="day.iso"
                                    x-bind:tabindex="day.iso === focused ? 0 : -1"
                                    x-bind:aria-label="dayLabel(day.iso)"
                                    x-bind:aria-disabled="isDisabled(day.iso) ? 'true' : null"
                                    x-bind:aria-current="day.iso === today ? 'date' : null"
                                    x-bind:data-outside="day.inMonth ? null : 'true'"
                                    x-bind:data-today="day.iso === today ? 'true' : null"
                                    x-bind:data-selected="state(day.iso).selected ? 'true' : null"
                                    x-bind:data-range-start="state(day.iso).start ? 'true' : null"
                                    x-bind:data-range-end="state(day.iso).end ? 'true' : null"
                                    x-bind:data-between="state(day.iso).between ? 'true' : null"
                                    x-on:click="choose(day.iso)"
                                    x-on:focus="focused = day.iso"
                                    x-on:mouseenter="hover(day.iso)"
                                    x-on:keydown="key($event)"
                                    x-text="numeral(day.day)"></button>
                        </td>
                    </template>
                </tr>
            </template>
        </tbody>
    </table>
    @if ($clearable)
        <div class="arch-date-calendar__footer"><button type="button" class="arch-button" data-variant="outline" data-color="secondary" data-size="sm" x-on:click="clear()">{{ __('architect::architect.date_calendar_clear') }}</button></div>
    @endif
    <template x-for="field in fields()" :key="field.name + field.value"><input type="hidden" x-bind:name="field.name" x-bind:value="field.value"></template>
    <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
</div>
