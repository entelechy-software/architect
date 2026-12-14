@props(['label', 'used', 'limit', 'unit' => null, 'breakdown' => []])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A context usage meter requires a non-empty label.');
    }
    if (! is_int($used) || $used < 0 || ! is_int($limit) || $limit < 1) {
        throw new \InvalidArgumentException('Context usage needs a non-negative integer used and a positive integer limit.');
    }
    if ($unit !== null && (! is_string($unit) || trim($unit) === '')) {
        throw new \InvalidArgumentException('A context usage unit must be a non-empty string or null.');
    }
    if (! is_array($breakdown) || ! array_is_list($breakdown) || count($breakdown) > 12) {
        throw new \InvalidArgumentException('A context usage breakdown must be a list of at most 12 entries.');
    }
    foreach ($breakdown as $__part) {
        if (! is_array($__part) || array_diff(array_keys($__part), ['label', 'value']) !== [] || ! isset($__part['label'], $__part['value']) || ! is_string($__part['label']) || ! is_int($__part['value']) || $__part['value'] < 0) {
            throw new \InvalidArgumentException('Each breakdown entry needs a label and a non-negative integer value.');
        }
    }
    $__percent = (int) min(100, round($used / $limit * 100));
    $__text = number_format($used).' / '.number_format($limit).($unit ? ' '.$unit : '');
@endphp
{{-- How much of a limited window (tokens, characters, items) is used: a native meter plus the numbers as text. --}}
<div {{ $attributes->class(['arch-context-usage']) }} data-level="{{ $__percent >= 90 ? 'high' : ($__percent >= 70 ? 'medium' : 'low') }}">
    <div class="arch-context-usage__header"><span>{{ $label }}</span><span>{{ $__text }} ({{ $__percent }}%)</span></div>
    <meter class="arch-context-usage__meter" min="0" max="{{ $limit }}" value="{{ min($used, $limit) }}" low="{{ (int) ($limit * 0.7) }}" high="{{ (int) ($limit * 0.9) }}" optimum="0" aria-label="{{ $label }}" aria-valuetext="{{ $__text }}"></meter>
    @if ($breakdown !== [])
        <dl class="arch-context-usage__breakdown">
            @foreach ($breakdown as $__part)<div><dt>{{ $__part['label'] }}</dt><dd>{{ number_format($__part['value']) }}</dd></div>@endforeach
        </dl>
    @endif
</div>
