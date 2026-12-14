@props(['title', 'description' => null, 'status' => 'done', 'icon' => null, 'open' => false])
@php
    if (! is_string($title) || trim($title) === '') {
        throw new \InvalidArgumentException('A trace line requires a non-empty title.');
    }
    if ($description !== null && ! is_string($description)) {
        throw new \InvalidArgumentException('A trace line description must be a string or null.');
    }
    $status = \Entelechy\Architect\Support\Style\LayoutOptions::choice('status', $status, ['pending', 'running', 'done', 'error']);
    if ($icon !== null && (! is_string($icon) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $icon) !== 1)) {
        throw new \InvalidArgumentException('A trace line icon must be a Font Awesome class list.');
    }
    if (! is_bool($open)) {
        throw new \InvalidArgumentException('A trace line open option must be true or false.');
    }
    $__detail = trim((string) $slot) !== '';
    $__icon = $icon ?? match ($status) {
        'pending' => 'far fa-circle',
        'running' => 'fas fa-spinner',
        'done' => 'fas fa-check',
        'error' => 'fas fa-triangle-exclamation',
    };
@endphp
<li {{ $attributes->class(['arch-trace-line']) }} data-status="{{ $status }}" @if ($status === 'running') aria-busy="true" @endif>
    @if ($__detail)
        <details class="arch-trace-line__details" @if ($open) open @endif>
            <summary class="arch-trace-line__row">
                <i class="arch-trace-line__icon {{ $__icon }}" aria-hidden="true"></i>
                <span class="arch-trace-line__title">{{ $title }}</span>
                <span class="arch-sr-only">{{ __('architect::architect.trace_status_'.$status) }}</span>
                @if ($description !== null && $description !== '')<span class="arch-trace-line__description">{{ $description }}</span>@endif
            </summary>
            <div class="arch-trace-line__detail">{{ $slot }}</div>
        </details>
    @else
        <div class="arch-trace-line__row">
            <i class="arch-trace-line__icon {{ $__icon }}" aria-hidden="true"></i>
            <span class="arch-trace-line__title">{{ $title }}</span>
            <span class="arch-sr-only">{{ __('architect::architect.trace_status_'.$status) }}</span>
            @if ($description !== null && $description !== '')<span class="arch-trace-line__description">{{ $description }}</span>@endif
        </div>
    @endif
</li>
