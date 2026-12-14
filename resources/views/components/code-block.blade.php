@props([
    'code', 'title' => null, 'label' => null, 'lineNumbers' => false, 'startLine' => 1, 'wrap' => false,
    'wrapToggle' => false, 'copy' => true, 'highlight' => [], 'diff' => false, 'language' => null, 'ansi' => false,
])
@php
    // The code is a prop, not the slot: a slot is raw markup, and code must never be interpreted as HTML.
    if (! is_string($code)) {
        throw new \InvalidArgumentException('A code block requires its code as a string.');
    }
    foreach (['title' => $title, 'label' => $label] as $__name => $__text) {
        if ($__text !== null && (! is_string($__text) || trim($__text) === '')) {
            throw new \InvalidArgumentException("A code block {$__name} must be a non-empty string or null.");
        }
    }
    foreach (['lineNumbers' => $lineNumbers, 'wrap' => $wrap, 'wrapToggle' => $wrapToggle, 'copy' => $copy, 'diff' => $diff, 'ansi' => $ansi] as $__name => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A code block {$__name} option must be true or false.");
        }
    }
    if (! is_int($startLine) || $startLine < 1 || $startLine > 1000000) {
        throw new \InvalidArgumentException('A code block start line must be a positive integer.');
    }
    if (! is_array($highlight) || ! array_is_list($highlight) || array_filter($highlight, static fn ($n): bool => ! is_int($n) || $n < 1) !== []) {
        throw new \InvalidArgumentException('Code block highlight must be a list of positive line numbers.');
    }
    if ($language !== null && (! is_string($language) || preg_match('/^[A-Za-z][A-Za-z0-9+#.-]{0,19}$/D', $language) !== 1)) {
        throw new \InvalidArgumentException('A code block language must be a short name such as php, json or bash, or null.');
    }
    if ($ansi && ($language !== null || $diff)) {
        throw new \InvalidArgumentException('ANSI output cannot also be syntax highlighted or shown as a diff.');
    }
    $__lines = preg_split('/\R/', rtrim($code, "\r\n")) ?: [''];
    $__markers = [];
    if ($diff) {
        foreach ($__lines as $__index => $__line) {
            if ($__line !== '' && in_array($__line[0], ['+', '-'], true)) {
                $__markers[$__index] = $__line[0];
                $__lines[$__index] = substr($__line, 1);
            }
        }
    }
    // Highlighted (or ANSI) code is lines of segments; anything unsupported or too large stays plain text.
    $__segments = $ansi
        ? \Entelechy\Architect\Support\Highlight\Ansi::parse($code)
        : ($language !== null ? \Entelechy\Architect\Support\Highlight\Highlighter::tokenize(implode("\n", $__lines), $language) : null);
    $__rows = $__segments ?? $__lines;
    // Every piece of text and every attribute value is escaped here; the classes and styles come from the parsers, never from the input.
    $__segmentHtml = static function (array $row): string {
        $html = '';
        foreach ($row as $segment) {
            $text = e($segment['text']);
            $class = $segment['class'] ?? null;
            $style = $segment['style'] ?? null;
            $html .= $class === null && $style === null
                ? $text
                : '<span'.($class !== null ? ' class="'.e($class).'"' : '').($style !== null ? ' style="'.e($style).'"' : '').'>'.$text.'</span>';
        }

        return $html;
    };
    $__name = $label ?? $title ?? __('architect::architect.code_block_label');
    $__showHeader = $title !== null || $copy || $wrapToggle;
@endphp
<div {{ $attributes->class(['arch-code-block']) }} @if ($__segments !== null && ! $ansi) data-language="{{ strtolower($language) }}" @endif data-wrap="{{ $wrap ? 'true' : 'false' }}" @if ($lineNumbers) data-line-numbers="true" @endif
     x-data="{ wrap: @js($wrap), copied: false, failed: false, timer: null,
         async copy() {
             try { await navigator.clipboard.writeText([...$refs.lines.children].map((line) => line.textContent).join('\n')); this.copied = true; this.failed = false; }
             catch (error) { this.failed = true; this.copied = false; }
             clearTimeout(this.timer);
             this.timer = setTimeout(() => { this.copied = false; this.failed = false; }, 2000);
         } }"
     x-bind:data-wrap="wrap ? 'true' : 'false'">
    @if ($__showHeader)
        <div class="arch-code-block__header">
            @if ($title !== null)<span class="arch-code-block__title">{{ $title }}</span>@endif
            <span class="arch-code-block__actions">
                @if ($wrapToggle)
                    <button type="button" class="arch-code-block__action" x-on:click="wrap = ! wrap" x-bind:aria-pressed="wrap ? 'true' : 'false'" aria-pressed="{{ $wrap ? 'true' : 'false' }}">{{ __('architect::architect.code_block_wrap') }}</button>
                @endif
                @if ($copy)
                    <button type="button" class="arch-code-block__action" x-on:click="copy()"><i class="fas fa-copy" aria-hidden="true"></i> {{ __('architect::architect.code_block_copy') }}</button>
                @endif
            </span>
        </div>
    @endif
    {{-- Deliberately not <pre><code>: page-wide highlighters (Prism, highlight.js) rewrite those and would destroy the line markup that Copy and numbering rely on. Lines keep their whitespace through CSS. --}}
    <div class="arch-code-block__scroller" dir="ltr" tabindex="0" role="region" aria-label="{{ $__name }}"><div x-ref="lines" class="arch-code-block__code" style="--arch-code-start: {{ $startLine - 1 }}">@foreach ($__rows as $__index => $__row)<span class="arch-code-block__line" @isset($__markers[$__index]) data-diff="{{ $__markers[$__index] === '+' ? 'add' : 'remove' }}" data-marker="{{ $__markers[$__index] }}" @endisset @if (in_array($startLine + $__index, $highlight, true)) data-highlighted="true" @endif>@if ($__segments === null){{ $__row }}@else{!! $__segmentHtml($__row) !!}@endif</span>@endforeach</div></div>
    <span class="arch-sr-only" role="status" aria-live="polite" x-text="copied ? @js(__('architect::architect.code_block_copied')) : (failed ? @js(__('architect::architect.code_block_copy_failed')) : '')"></span>
</div>
