@props(['label' => null])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A trace requires a non-empty accessible label.');
    }
@endphp
{{-- An ordered list of steps (reasoning, tool calls, sources); each step is a <x-architect::trace-line>. --}}
<ol {{ $attributes->class(['arch-trace']) }} aria-label="{{ $label }}">{{ $slot }}</ol>
