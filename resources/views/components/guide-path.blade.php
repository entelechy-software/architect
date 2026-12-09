@props(['name', 'label', 'steps', 'overlay' => true])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A guide path name must start with a letter and contain only letters, numbers, underscores or hyphens.');
    }
    if (! is_string($label) || trim($label) === '' || ! is_array($steps) || ! array_is_list($steps) || count($steps) === 0 || ! is_bool($overlay)) {
        throw new \InvalidArgumentException('A guide path requires a label, a non-empty list of steps and a boolean overlay.');
    }
    foreach ($steps as $step) {
        if (! is_array($step) || array_diff(array_keys($step), ['target', 'title', 'description', 'placement']) !== []
            || ! isset($step['target'], $step['title'], $step['description'])
            || ! is_string($step['target']) || preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $step['target']) !== 1
            || ! is_string($step['title']) || trim($step['title']) === ''
            || ! is_string($step['description']) || trim($step['description']) === ''
            || (isset($step['placement']) && ! in_array($step['placement'], ['top', 'bottom', 'start', 'end'], true))) {
            throw new \InvalidArgumentException('Each guide path step needs a target element ID, title, description and optional top, bottom, start or end placement.');
        }
    }
    $id = 'arch-guide-'.$name;
@endphp
<div {{ $attributes->class(['arch-guide-path']) }}
     data-guide-name="{{ $name }}"
     x-data="architectGuidePath({ steps: @js($steps), overlay: @js($overlay) })"
     x-on:keydown.escape.window="if (open) { $event.preventDefault(); close('skip') }">
    <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-ref="trigger" x-on:click="start()" x-cloak>{{ $label }}</button>
    <noscript>
        <section aria-label="{{ $label }}">
            <ol>
                @foreach ($steps as $step)
                    <li><a href="#{{ $step['target'] }}">{{ $step['title'] }}</a>: {{ $step['description'] }}</li>
                @endforeach
            </ol>
        </section>
    </noscript>
    <template x-teleport="body">
        <div x-show="open" x-cloak>
            <div class="arch-guide-path__highlight" :class="{ 'arch-guide-path__highlight--overlay': overlay }" x-show="targetAvailable" x-bind:style="highlightStyle" aria-hidden="true"></div>
            <section class="arch-guide-path__panel" role="dialog" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-description"
                     x-ref="panel" x-bind:style="panelStyle" tabindex="-1">
                <p class="arch-guide-path__count" aria-live="polite">
                    <span>{{ __('architect::architect.guide_step') }}</span> <span x-text="index + 1"></span> / <span x-text="steps.length"></span>
                </p>
                <div aria-live="polite" aria-atomic="true">
                    <h2 id="{{ $id }}-title" x-text="steps[index].title"></h2>
                    <p id="{{ $id }}-description" x-text="steps[index].description"></p>
                </div>
                <p class="arch-guide-path__error" role="status" x-show="targetAvailable === false">{{ __('architect::architect.guide_target_unavailable') }}</p>
                <div class="arch-guide-path__actions">
                    <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-on:click="close('skip')">{{ __('architect::architect.guide_skip') }}</button>
                    <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-on:click="previous()" x-bind:disabled="index === 0">{{ __('architect::architect.guide_back') }}</button>
                    <button type="button" class="arch-button" data-variant="solid" data-color="primary" x-ref="next" x-on:click="next()" x-text="index === steps.length - 1 ? @js(__('architect::architect.guide_finish')) : @js(__('architect::architect.guide_next'))"></button>
                </div>
            </section>
        </div>
    </template>
</div>
