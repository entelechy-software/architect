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
                'largerThan' => __('architect::architect.forms_larger_than_size_limit', ['size' => ':size']),
                'typeNotAccepted' => __('architect::architect.forms_file_type_not_accepted'),
                'ready' => __('architect::architect.forms_image_loaded_drag_or_use_the_arrow_keys_to_position_it_plus_and_minus_to_zoom'),
                'unreadable' => __('architect::architect.forms_that_file_could_not_be_read_as_an_image'),
                'failed' => __('architect::architect.forms_the_image_could_not_be_cropped'),
                'uploaded' => __('architect::architect.forms_cropped_image_uploaded'),
                'uploadFailed' => __('architect::architect.forms_upload_failed'),
                'removed' => __('architect::architect.forms_image_removed'),
            ]),
         })">
        <input type="file" id="field-{{ $field->getName() }}" class="arch-file-upload__input" x-ref="input" accept="{{ $field->getAccept() }}" x-on:change="onChoose($event)">

        {{-- Cropped result --}}
        <div x-show="resultUrl && !source" x-cloak style="display:flex;align-items:center;gap:1rem">
            <img :src="resultUrl" alt="{{ __('architect::architect.forms_cropped_image') }}" style="max-width:12rem;max-height:12rem;object-fit:contain;border-radius:{{ $field->isCircular() ? '9999px' : '0.5rem' }};border:1px solid var(--arch-color-border)">
            <span style="display:flex;gap:0.5rem;flex-wrap:wrap">
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="browse()">{{ __('architect::architect.forms_change') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="danger" data-size="sm" x-on:click="remove()">{{ __('architect::architect.forms_remove') }}</button>
            </span>
        </div>

        {{-- Nothing chosen yet --}}
        <div x-show="!source && !resultUrl" style="display:flex;align-items:center;gap:0.75rem">
            <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="md" x-on:click="browse()">{{ __('architect::architect.forms_choose_image') }}</button>
            <span class="arch-file-upload__hint">{{ __('architect::architect.forms_then_crop_it_to_width_height', ['width' => $field->getOutputWidth(), 'height' => $field->getOutputHeight()]) }}</span>
        </div>

        {{-- Cropper --}}
        <div x-show="source" x-cloak>
            <div class="arch-image-crop__frame"
                 tabindex="0"
                 role="group"
                 aria-label="{{ __('architect::architect.forms_crop_area_drag_the_image_or_use_the_arrow_keys_to_move_it_and_plus_and_minus_to_zoom') }}"
                 :style="`position:relative;overflow:hidden;touch-action:none;cursor:grab;width:${frameW}px;height:${frameH}px;max-width:100%;background:#000;border-radius:{{ $field->isCircular() ? '9999px' : '0.5rem' }}`"
                 x-on:pointerdown.prevent="startDrag($event)"
                 x-on:keydown="onKey($event)">
                <img x-show="sourceUrl" :src="sourceUrl" alt="" draggable="false" :style="imageStyle">
            </div>
            <label style="display:flex;align-items:center;gap:0.5rem;margin-top:0.75rem;max-width:{{ 320 }}px">
                <span class="arch-file-upload__hint">{{ __('architect::architect.forms_zoom') }}</span>
                <input type="range" min="1" max="4" step="0.01" :value="zoom" x-on:input="setZoom($event.target.value)" style="flex:1" aria-label="{{ __('architect::architect.forms_zoom') }}">
            </label>
            <div style="display:flex;gap:0.5rem;margin-top:0.75rem">
                <button type="button" class="arch-button" data-variant="solid" data-color="primary" data-size="md" :disabled="busy" x-on:click="crop()">{{ __('architect::architect.forms_crop_use') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="md" :disabled="busy" x-on:click="cancel()">{{ __('architect::architect.cancel_button') }}</button>
            </div>
        </div>

        <div class="arch-progress" x-show="progress !== null" x-cloak role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress ?? 0" aria-label="{{ __('architect::architect.forms_upload_progress') }}" style="margin-top:0.5rem">
            <div class="arch-progress__track"><div class="arch-progress__fill" :style="{ width: (progress ?? 0) + '%' }"></div></div>
        </div>
        <p class="arch-file-upload__error" x-show="error" x-text="error" role="alert"></p>
        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
    </div>
    @include('architect::forms.partials.nested-errors')
</x-architect::field-wrapper>
