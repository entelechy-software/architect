@props(['command', 'output' => '', 'status' => 'done', 'exitCode' => null, 'ansi' => true, 'streamUrl' => null, 'autostart' => true, 'maxLines' => 2000])
@php
    if (! is_string($command) || trim($command) === '') {
        throw new \InvalidArgumentException('A terminal requires a non-empty command.');
    }
    if (! is_string($output)) {
        throw new \InvalidArgumentException('Terminal output must be a string.');
    }
    $status = \Entelechy\Architect\Support\Style\LayoutOptions::choice('status', $status, ['running', 'done', 'error', 'stopped']);
    if ($exitCode !== null && ! is_int($exitCode)) {
        throw new \InvalidArgumentException('A terminal exit code must be an integer or null.');
    }
    foreach (['ansi' => $ansi, 'autostart' => $autostart] as $__name => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A terminal {$__name} option must be true or false.");
        }
    }
    if ($streamUrl !== null && (! is_string($streamUrl) || ! \Entelechy\Architect\Elemental\SafeUrl::allows($streamUrl) || preg_match('#^(mailto|tel):#i', $streamUrl) === 1)) {
        throw new \InvalidArgumentException('A terminal stream URL must be a relative or http(s) URL.');
    }
    if (! is_int($maxLines) || $maxLines < 10 || $maxLines > 20000) {
        throw new \InvalidArgumentException('A terminal maximum line count must be between 10 and 20000.');
    }
    $__streaming = $streamUrl !== null;
    $__options = [
        'url' => $streamUrl, 'autostart' => $autostart, 'maxLines' => $maxLines, 'status' => $status, 'exitCode' => $exitCode,
        'labels' => [
            'running' => __('architect::architect.terminal_running'), 'finished' => __('architect::architect.terminal_finished'), 'failed' => __('architect::architect.terminal_failed'),
            'stopped' => __('architect::architect.stream_stopped'), 'interrupted' => __('architect::architect.stream_interrupted'), 'unreachable' => __('architect::architect.stream_unreachable'),
        ],
    ];
@endphp
{{-- A command and its output, with the run state. The output is shown as given and escaped; ANSI colour and style codes are interpreted
     (`:ansi="false"` shows them as they are). With `stream-url` the output is read from a Server-Sent Events endpoint as it is produced
     (see Support\Stream\StreamResponse): it starts at once, or on the Start button with `:autostart="false"`; Stop ends the reading, not
     the work on the server. The endpoint must authorise the request. --}}
<div {{ $attributes->class(['arch-terminal']) }} data-status="{{ $__streaming && ! $autostart ? 'idle' : $status }}" @if ($status === 'running' && ! $__streaming) aria-busy="true" @endif
     @if ($__streaming) wire:ignore x-data="architectTerminal(@js($__options))" x-bind:data-status="status" x-bind:aria-busy="status === 'running' ? 'true' : 'false'" @endif>
    <div class="arch-terminal__header">
        <span class="arch-terminal__command"><span aria-hidden="true">$ </span>{{ $command }}</span>
        @if ($__streaming)
            <span class="arch-terminal__controls">
                <span class="arch-terminal__status" role="status">
                    <i class="fas fa-spinner arch-terminal__spinner" aria-hidden="true" x-show="status === 'running'"></i> <span x-text="statusText"></span>
                </span>
                <button type="button" class="arch-code-block__action" x-show="status === 'running'" x-cloak x-on:click="stop()">{{ __('architect::architect.stream_stop') }}</button>
                <button type="button" class="arch-code-block__action" x-show="canStart" x-cloak x-on:click="start()">{{ __('architect::architect.stream_start') }}</button>
            </span>
        @else
            <span class="arch-terminal__status" role="status">
                @if ($status === 'running')<i class="fas fa-spinner arch-terminal__spinner" aria-hidden="true"></i> {{ __('architect::architect.terminal_running') }}
                @elseif ($status === 'error'){{ __('architect::architect.terminal_failed') }}@if ($exitCode !== null) ({{ $exitCode }})@endif
                @elseif ($status === 'stopped'){{ __('architect::architect.stream_stopped') }}
                @else{{ __('architect::architect.terminal_finished') }}@endif
            </span>
        @endif
    </div>
    @if ($output !== '' || $__streaming)<x-architect::code-block :code="$output" :ansi="$ansi" :copy="true" :wrap-toggle="true" :label="__('architect::architect.terminal_output')" />@endif
    @if ($__streaming)<p class="arch-terminal__note" x-show="truncated" x-cloak>{{ __('architect::architect.stream_truncated') }}</p>@endif
</div>
