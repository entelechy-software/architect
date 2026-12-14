@props([
    'label', 'name', 'mode' => 'single', 'value' => null, 'min' => null, 'max' => null, 'disabled' => [], 'disabledWeekdays' => [],
    'weekStartsOn' => 1, 'locale' => null, 'timezone' => null, 'dropdowns' => false, 'clearable' => false, 'placeholder' => null, 'id' => null,
])
@php
    if ($id !== null && (! is_string($id) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1)) {
        throw new \InvalidArgumentException('A date picker id must be letters, digits, hyphens and underscores, starting with a letter.');
    }
    if ($placeholder !== null && ! is_string($placeholder)) {
        throw new \InvalidArgumentException('A date picker placeholder must be a string or null.');
    }
    // The calendar validates every other option; ask it for the normalised value so the button and the grid agree.
    $mode = \Entelechy\Architect\Support\Style\LayoutOptions::choice('mode', $mode, \Entelechy\Architect\Elemental\DateCalendarOptions::MODES);
    $__value = \Entelechy\Architect\Elemental\DateCalendarOptions::value($value, $mode);
    $__options = [
        'value' => $__value,
        'mode' => $mode,
        'locale' => \Entelechy\Architect\Elemental\DateCalendarOptions::locale($locale),
        'placeholder' => $placeholder ?? __('architect::architect.date_picker_placeholder'),
        'selectedCount' => __('architect::architect.date_calendar_selected_count'),
    ];
@endphp
{{-- A button showing the chosen date or range that opens a date calendar below it. Takes the date-calendar options. Escape, an outside click,
     leaving the popup, and completing a single date or a range close it; focus returns to the button. Dispatches architect:date-picker:change
     { name, mode, value } and posts like the calendar (name, name[start]/name[end], name[]). --}}
<div {{ $attributes->class(['arch-date-picker']) }} x-data="architectDatePicker(@js($__options))"
     x-on:click.outside="if (open) close(false)" x-on:keydown.escape.stop="if (open) close()" x-on:focusout="focusout($event)"
     x-on:architect:date-calendar:change="changed($event)">
    <button type="button" x-ref="trigger" class="arch-button arch-date-picker__trigger" data-variant="outline" data-color="secondary" @if ($id) id="{{ $id }}" @endif
            aria-haspopup="dialog" x-bind:aria-expanded="open ? 'true' : 'false'" aria-label="{{ $label }}: {{ $__options['placeholder'] }}" x-bind:aria-label="@js($label) + ': ' + text" x-on:click="toggle()">
        <i class="far fa-calendar" aria-hidden="true"></i>
        <span x-text="text">{{ $__options['placeholder'] }}</span>
    </button>
    <div class="arch-date-picker__panel" role="dialog" aria-label="{{ $label }}" x-show="open" x-cloak>
        <x-architect::date-calendar :label="$label" :name="$name" :mode="$mode" :value="$value" :min="$min" :max="$max" :disabled="$disabled"
            :disabled-weekdays="$disabledWeekdays" :week-starts-on="$weekStartsOn" :locale="$locale" :timezone="$timezone" :dropdowns="$dropdowns" :clearable="$clearable" />
    </div>
</div>
