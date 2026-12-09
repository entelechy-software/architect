@props([
    'label',
    'value' => null,
    'max' => 100,
    'variant' => 'circle',
    'color' => 'primary',
    'showValue' => true,
])

@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A measure ring requires a non-empty label.');
    }
    if (! is_numeric($max) || ! is_finite((float) $max) || (float) $max <= 0) {
        throw new \InvalidArgumentException('A measure ring maximum must be a positive finite number.');
    }
    $max = (float) $max;
    if ($value !== null && (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0 || (float) $value > $max)) {
        throw new \InvalidArgumentException('A measure ring value must be between zero and its maximum.');
    }
    $value = $value === null ? null : (float) $value;
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['circle', 'dashboard']);
    $color = \Entelechy\Architect\Support\Style\LayoutOptions::choice('color', $color, ['primary', 'success', 'warning', 'danger']);
    $sweep = $variant === 'dashboard' ? 75 : 100;
    $ratio = $value === null ? null : $value / $max;
    $filled = $ratio === null ? $sweep / 3 : $sweep * $ratio;
    $dash = number_format($filled, 6, '.', '');
    $percentage = null;
    if ($showValue && $ratio !== null) {
        $formatter = new \NumberFormatter(\Entelechy\Architect\Support\LocaleFormatter::locale(), \NumberFormatter::PERCENT);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);
        $percentage = $formatter->format($ratio);
        if ($percentage === false) {
            throw new \RuntimeException('Unable to format the measure ring percentage.');
        }
    }
@endphp

<div {{ $attributes->class(['arch-measure-ring'])->merge(['data-variant' => $variant, 'data-color' => $color]) }}>
    <div class="arch-measure-ring__visual" role="progressbar" aria-label="{{ $label }}"
         aria-valuemin="0" aria-valuemax="{{ $max }}" @if ($value !== null) aria-valuenow="{{ $value }}" @endif>
        <svg class="arch-measure-ring__svg" viewBox="0 0 100 100" aria-hidden="true">
            <circle class="arch-measure-ring__track" cx="50" cy="50" r="44" pathLength="100" stroke-dasharray="{{ $sweep }} 100" />
            @if ($value === null || $value > 0)
                <circle class="arch-measure-ring__fill" cx="50" cy="50" r="44" pathLength="100" stroke-dasharray="{{ $dash }} 100" />
            @endif
        </svg>
        @if ($percentage !== null)<span class="arch-measure-ring__value" aria-hidden="true">{{ $percentage }}</span>@endif
    </div>
    <div class="arch-measure-ring__label">{{ $label }}</div>
</div>
