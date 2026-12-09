@props([
    'icon'        => 'fas fa-inbox',
    'title'       => '',
    'description' => null,
])

<div class="arch-empty-state" {{ $attributes }}>
    <div class="arch-empty-state__icon" aria-hidden="true">
        <i class="{{ $icon }}" aria-hidden="true"></i>
    </div>
    <div class="arch-empty-state__message" role="status" aria-live="polite">
        <p class="arch-empty-state__title">{{ $title }}</p>
        @if($description)
            <p class="arch-empty-state__description">{{ $description }}</p>
        @endif
    </div>
    @isset($action)
        <div class="arch-empty-state__action">{{ $action }}</div>
    @endisset
</div>
