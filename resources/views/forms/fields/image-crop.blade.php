@php /** @var \Entelechy\Architect\Forms\Fields\ImageCropField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-image-crop"
         wire:ignore
         x-data="architectImageCrop({
            wireField: @js('formData.'.$field->getName()),
            ratio: @js($field->getRatio()),
            outputWidth: @js($field->getOutputWidth()),
            mime: @js($field->getMimeType()),
            quality: @js($field->getQuality()),
            accept: @js($field->getAccept()),
            maxSizeKb: @js($field->getMaxSizeKb()),
            labels: @js([
                'ready' => __('Image loaded. Drag or use the arrow keys to position it, plus and minus to zoom.'),
                'unreadable' => __('That file could not be read as an image'),
                'failed' => __('The image could not be cropped'),
                'uploaded' => __('Cropped image uploaded'),
                'uploadFailed' => __('Upload failed'),
                'removed' => __('Image removed'),
            ]),
         })">
        <input type="file" id="field-{{ $field->getName() }}" class="arch-file-upload__input" x-ref="input" accept="{{ $field->getAccept() }}" x-on:change="onChoose($event)">

        {{-- Cropped result --}}
        <div x-show="resultUrl && !source" x-cloak style="display:flex;align-items:center;gap:1rem">
            <img :src="resultUrl" alt="{{ __('Cropped image') }}" style="max-width:12rem;max-height:12rem;object-fit:contain;border-radius:{{ $field->isCircular() ? '9999px' : '0.5rem' }};border:1px solid var(--arch-color-border)">
            <span style="display:flex;gap:0.5rem;flex-wrap:wrap">
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="browse()">{{ __('Change') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="danger" data-size="sm" x-on:click="remove()">{{ __('Remove') }}</button>
            </span>
        </div>

        {{-- Nothing chosen yet --}}
        <div x-show="!source && !resultUrl" style="display:flex;align-items:center;gap:0.75rem">
            <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="md" x-on:click="browse()">{{ __('Choose image') }}</button>
            <span class="arch-file-upload__hint">{{ __('Then crop it to :width × :height', ['width' => $field->getOutputWidth(), 'height' => $field->getOutputHeight()]) }}</span>
        </div>

        {{-- Cropper --}}
        <div x-show="source" x-cloak>
            <div class="arch-image-crop__frame"
                 tabindex="0"
                 role="group"
                 aria-label="{{ __('Crop area. Drag the image, or use the arrow keys to move it and plus and minus to zoom.') }}"
                 :style="`position:relative;overflow:hidden;touch-action:none;cursor:grab;width:${frameW}px;height:${frameH}px;max-width:100%;background:#000;border-radius:{{ $field->isCircular() ? '9999px' : '0.5rem' }}`"
                 x-on:pointerdown.prevent="startDrag($event)"
                 x-on:keydown="onKey($event)">
                <img x-show="sourceUrl" :src="sourceUrl" alt="" draggable="false" :style="imageStyle">
            </div>
            <label style="display:flex;align-items:center;gap:0.5rem;margin-top:0.75rem;max-width:{{ 320 }}px">
                <span class="arch-file-upload__hint">{{ __('Zoom') }}</span>
                <input type="range" min="1" max="4" step="0.01" :value="zoom" x-on:input="setZoom($event.target.value)" style="flex:1" aria-label="{{ __('Zoom') }}">
            </label>
            <div style="display:flex;gap:0.5rem;margin-top:0.75rem">
                <button type="button" class="arch-button" data-variant="solid" data-color="primary" data-size="md" :disabled="busy" x-on:click="crop()">{{ __('Crop & use') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="md" :disabled="busy" x-on:click="cancel()">{{ __('Cancel') }}</button>
            </div>
        </div>

        <div class="arch-progress" x-show="progress !== null" x-cloak role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress ?? 0" aria-label="{{ __('Upload progress') }}" style="margin-top:0.5rem">
            <div class="arch-progress__track"><div class="arch-progress__fill" :style="{ width: (progress ?? 0) + '%' }"></div></div>
        </div>
        <p class="arch-file-upload__error" x-show="error" x-text="error" role="alert"></p>
        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
    </div>
    @include('architect::forms.partials.nested-errors')
</x-architect::field-wrapper>
