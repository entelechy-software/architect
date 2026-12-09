@props([
    'title' => '',
    'timestamp' => '',
    'icon' => null,
    'color' => 'primary',
    'isLast' => false,
])

<div {{ $attributes->merge([
    'class' => 'arch-timeline-item',
    'role' => 'listitem',
    'data-color' => $color,
] + ($isLast ? ['data-last' => 'true'] : [])) }}>
    <div class="arch-timeline-item__indicator" aria-hidden="true">
        @if ($icon)<x-architect::icon :name="$icon" size="sm" />@endif
    </div>
    <div class="arch-timeline-item__connector" aria-hidden="true"></div>
    <div class="arch-timeline-item__content">
        <p class="arch-timeline-item__title">{{ $title }}</p>
        <time class="arch-timeline-item__timestamp">{{ $timestamp }}</time>
        @if ($slot->isNotEmpty())
            <div class="arch-timeline-item__body">{{ $slot }}</div>
        @endif
    </div>
</div>
