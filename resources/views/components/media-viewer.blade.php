@props(['label', 'images', 'size' => 'standard', 'showCaptions' => true])
@php
    $size = \Entelechy\Architect\Support\Style\LayoutOptions::choice('size', $size, ['compact', 'standard', 'wide']);
    if (! is_bool($showCaptions)) {
        throw new \InvalidArgumentException('Media viewer showCaptions must be a boolean.');
    }
    if (! is_string($label) || trim($label) === '' || ! is_array($images) || ! array_is_list($images) || $images === []) {
        throw new \InvalidArgumentException('A media viewer requires a non-empty label and image list.');
    }
    foreach ($images as $image) {
        if (! is_array($image) || ! isset($image['src'], $image['alt'])
            || ! is_string($image['src']) || trim($image['src']) === ''
            || ! is_string($image['alt']) || trim($image['alt']) === ''
            || (isset($image['thumbnail']) && (! is_string($image['thumbnail']) || trim($image['thumbnail']) === ''))
            || (isset($image['caption']) && ! is_string($image['caption']))) {
            throw new \InvalidArgumentException('Each media viewer image requires a non-empty src and alt, with optional thumbnail and caption strings.');
        }
    }
@endphp
<div {{ $attributes->class(['arch-media-viewer']) }}
     x-data="{
        images: @js($images), current: null, state: 'idle',
        open(index) { if (!this.$refs.dialog.open) { this.current = index; this.state = 'loading'; this.$refs.dialog.showModal(); } },
        move(delta) { const next = this.current + delta; if (next >= 0 && next < this.images.length) { this.state = 'loading'; this.current = next; } },
        close() { this.$refs.dialog.close(); }
     }">
    <div class="arch-media-viewer__thumbnails" role="group" aria-label="{{ $label }}">
        @foreach ($images as $index => $image)
            <button type="button" class="arch-media-viewer__thumbnail" x-on:click="open({{ $index }})"
                    aria-label="{{ __('architect::architect.media_viewer_open', ['label' => $image['alt']]) }}">
                <img src="{{ $image['thumbnail'] ?? $image['src'] }}" alt="" loading="lazy">
            </button>
        @endforeach
    </div>
    <dialog class="arch-media-viewer__dialog" data-size="{{ $size }}" x-ref="dialog" aria-label="{{ $label }}"
            x-on:close="current = null; state = 'idle'"
            x-on:keydown.escape.stop.prevent="close()"
            x-on:keydown.left.prevent="move(getComputedStyle($refs.dialog).direction === 'rtl' ? 1 : -1)"
            x-on:keydown.right.prevent="move(getComputedStyle($refs.dialog).direction === 'rtl' ? -1 : 1)">
        <div class="arch-media-viewer__toolbar">
            <span aria-live="polite" x-text="current === null ? '' : @js(__('architect::architect.media_viewer_count')).replace(':current', new Intl.NumberFormat(@js(\Entelechy\Architect\Support\LocaleFormatter::locale())).format(current + 1)).replace(':total', new Intl.NumberFormat(@js(\Entelechy\Architect\Support\LocaleFormatter::locale())).format(images.length))"></span>
            <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-on:click="close()">{{ __('architect::architect.close_button') }}</button>
        </div>
        <div class="arch-media-viewer__content">
            <p role="status" x-show="state === 'loading'">{{ __('architect::architect.media_viewer_loading') }}</p>
            <p role="alert" x-show="state === 'error'">{{ __('architect::architect.media_viewer_error') }}</p>
            <template x-for="(image, index) in images" :key="index">
                <template x-if="current === index">
                    <figure>
                        <img x-bind:src="image.src" x-bind:alt="image.alt" x-show="state === 'ready'"
                             x-on:load="if (current === index) state = 'ready'" x-on:error="if (current === index) state = 'error'">
                        @if ($showCaptions)<figcaption x-show="image.caption" x-text="image.caption"></figcaption>@endif
                    </figure>
                </template>
            </template>
        </div>
        @if (count($images) > 1)
            <div class="arch-media-viewer__navigation">
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-on:click="move(-1)" x-bind:disabled="current === 0">{{ __('architect::architect.media_viewer_previous') }}</button>
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-on:click="move(1)" x-bind:disabled="current === images.length - 1">{{ __('architect::architect.media_viewer_next') }}</button>
            </div>
        @endif
    </dialog>
</div>
