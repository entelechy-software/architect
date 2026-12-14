@props(['message', 'frames', 'type' => null, 'collapseInternal' => true])
@php
    if (! is_string($message) || trim($message) === '') {
        throw new \InvalidArgumentException('A stack trace requires a non-empty message.');
    }
    if ($type !== null && (! is_string($type) || trim($type) === '')) {
        throw new \InvalidArgumentException('A stack trace type must be a non-empty string or null.');
    }
    if (! is_bool($collapseInternal)) {
        throw new \InvalidArgumentException('A stack trace collapseInternal option must be true or false.');
    }
    if (! is_array($frames) || ! array_is_list($frames) || count($frames) > 200) {
        throw new \InvalidArgumentException('A stack trace requires a list of at most 200 frames.');
    }
    foreach ($frames as $__frame) {
        if (! is_array($__frame) || array_diff(array_keys($__frame), ['function', 'file', 'line', 'internal']) !== [] || ! isset($__frame['function']) || ! is_string($__frame['function'])
            || (isset($__frame['file']) && ! is_string($__frame['file'])) || (isset($__frame['line']) && ! is_int($__frame['line'])) || (isset($__frame['internal']) && ! is_bool($__frame['internal']))) {
            throw new \InvalidArgumentException('Each frame needs a function name and may have a file, a line and an internal flag.');
        }
    }
    $__own = array_values(array_filter($frames, static fn (array $f): bool => ! ($f['internal'] ?? false) || ! $collapseInternal));
    $__hidden = count($frames) - count($__own);
    $__line = static fn (array $f): string => ($f['file'] ?? '').(isset($f['line']) ? ':'.$f['line'] : '');
@endphp
{{-- An error and where it happened. Frames flagged `internal` (framework or vendor code) are folded away by default. File paths can be sensitive:
     only show them to people who may see them. --}}
<div {{ $attributes->class(['arch-stack-trace']) }} role="group" aria-label="{{ __('architect::architect.stack_trace_label') }}">
    <div class="arch-stack-trace__error"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> @if ($type !== null)<strong>{{ $type }}</strong>: @endif{{ $message }}</div>
    <ol class="arch-stack-trace__frames">
        @foreach ($__own as $__frame)
            <li class="arch-stack-trace__frame" @if ($__frame['internal'] ?? false) data-internal="true" @endif><span class="arch-stack-trace__function">{{ $__frame['function'] }}</span> <span class="arch-stack-trace__location">{{ $__line($__frame) }}</span></li>
        @endforeach
    </ol>
    @if ($__hidden > 0)
        <details class="arch-stack-trace__internal">
            <summary>{{ trans_choice('architect::architect.stack_trace_internal', $__hidden, ['count' => $__hidden]) }}</summary>
            <ol class="arch-stack-trace__frames">
                @foreach ($frames as $__frame)@if ($__frame['internal'] ?? false)<li class="arch-stack-trace__frame" data-internal="true"><span class="arch-stack-trace__function">{{ $__frame['function'] }}</span> <span class="arch-stack-trace__location">{{ $__line($__frame) }}</span></li>@endif @endforeach
            </ol>
        </details>
    @endif
</div>
