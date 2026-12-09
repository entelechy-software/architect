@props([
    'type' => 'info',
    'title' => null,
    'announce' => 'off',
])

@php
    $type = \Entelechy\Architect\Support\Style\LayoutOptions::choice('type', $type, ['info', 'success', 'warning', 'danger']);
    $announce = \Entelechy\Architect\Support\Style\LayoutOptions::choice('announce', $announce, ['off', 'polite', 'assertive']);
    $icon = match ($type) {
        'info' => 'fa-circle-info',
        'success' => 'fa-circle-check',
        'warning' => 'fa-triangle-exclamation',
        'danger' => 'fa-circle-xmark',
    };
@endphp

<div {{ $attributes->class(['arch-callout', 'arch-outcome-panel']) }} data-type="{{ $type }}">
    <div class="arch-callout__icon" aria-hidden="true"><i class="fas {{ $icon }}"></i></div>
    <div class="arch-callout__body">
        <div @if ($announce === 'polite') role="status" @elseif ($announce === 'assertive') role="alert" @endif>
            @if ($title !== null)<p class="arch-callout__title">{{ $title }}</p>@endif
            <div class="arch-callout__content">{{ $slot }}</div>
        </div>
        @isset($action)<div class="arch-outcome-panel__action">{{ $action }}</div>@endisset
    </div>
</div>
