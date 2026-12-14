@props(['name', 'status' => 'completed', 'input' => null, 'output' => null, 'duration' => null, 'open' => null])
@php
    if (! is_string($name) || trim($name) === '') {
        throw new \InvalidArgumentException('A tool call requires a non-empty name.');
    }
    $status = \Entelechy\Architect\Support\Style\LayoutOptions::choice('status', $status, ['pending', 'running', 'completed', 'error']);
    foreach (['input' => $input, 'output' => $output] as $__field => $__value) {
        if ($__value !== null && ! is_string($__value) && ! is_array($__value)) {
            throw new \InvalidArgumentException("A tool call {$__field} must be a string, an array or null.");
        }
    }
    if ($duration !== null && (! is_string($duration) || trim($duration) === '')) {
        throw new \InvalidArgumentException('A tool call duration must be a non-empty string such as 1.2s, or null.');
    }
    if ($open !== null && ! is_bool($open)) {
        throw new \InvalidArgumentException('A tool call open option must be true, false or null.');
    }
    $__text = static fn (string|array|null $value): ?string => $value === null ? null : (is_array($value) ? json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $value);
    $__input = $__text($input);
    $__output = $__text($output);
    $__icon = ['pending' => 'far fa-circle', 'running' => 'fas fa-spinner', 'completed' => 'fas fa-check', 'error' => 'fas fa-triangle-exclamation'][$status];
@endphp
{{-- A tool call from input to output. Input and output are shown as given (arrays as JSON), so only pass what the reader may see. --}}
<details {{ $attributes->class(['arch-tool']) }} data-status="{{ $status }}" @if ($open ?? ($status === 'error')) open @endif @if ($status === 'running') aria-busy="true" @endif>
    <summary class="arch-tool__summary">
        <i class="{{ $__icon }} arch-tool__icon" aria-hidden="true"></i>
        <span class="arch-tool__name">{{ $name }}</span>
        <span class="arch-tool__status">{{ __('architect::architect.tool_status_'.$status) }}</span>
        @if ($duration !== null)<span class="arch-tool__duration">{{ $duration }}</span>@endif
    </summary>
    <div class="arch-tool__body">
        @if ($__input !== null)
            <div class="arch-tool__section"><div class="arch-tool__heading">{{ __('architect::architect.tool_input') }}</div><x-architect::code-block :code="$__input" :copy="true" :label="$name.' '.__('architect::architect.tool_input')" /></div>
        @endif
        @if ($__output !== null)
            <div class="arch-tool__section"><div class="arch-tool__heading">{{ $status === 'error' ? __('architect::architect.tool_error') : __('architect::architect.tool_output') }}</div><x-architect::code-block :code="$__output" :copy="true" :wrap="true" :label="$name.' '.__('architect::architect.tool_output')" /></div>
        @endif
        {{ $slot }}
    </div>
</details>
