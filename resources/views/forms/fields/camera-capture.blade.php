@php /** @var \Entelechy\Architect\Forms\Fields\CameraCaptureField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-camera-capture"
         wire:ignore
         x-data="architectCameraCapture({
            wireField: @js('formData.'.$field->getName()),
            facingMode: @js($field->getFacingMode()),
            maxWidth: @js($field->getMaxWidth()),
            mime: @js($field->getMimeType()),
            quality: @js($field->getQuality()),
            labels: @js([
                'unsupported' => __('architect::architect.forms_camera_access_needs_a_secure_https_page_and_a_supported_browser'),
                'denied' => __('architect::architect.forms_camera_permission_was_denied'),
                'noCamera' => __('architect::architect.forms_no_camera_could_be_started'),
                'live' => __('architect::architect.forms_camera_is_on'),
                'failed' => __('architect::architect.forms_the_photo_could_not_be_captured'),
                'uploaded' => __('architect::architect.forms_photo_uploaded'),
                'uploadFailed' => __('architect::architect.forms_upload_failed'),
                'removed' => __('architect::architect.forms_photo_removed'),
            ]),
         })">
        <div x-show="!active && !resultUrl" style="display:flex;align-items:center;gap:0.75rem">
            <button type="button" id="field-{{ $field->getName() }}" aria-label="{{ __('architect::architect.forms_start_camera') }}" class="arch-button" data-variant="outline" data-color="primary" data-size="md" x-on:click="start()">{{ __('architect::architect.forms_start_camera') }}</button>
            <span class="arch-file-upload__hint">{{ __('architect::architect.forms_your_browser_will_ask_for_permission') }}</span>
        </div>

        <div x-show="active" x-cloak>
            <video x-ref="video" autoplay playsinline muted
                   aria-label="{{ __('architect::architect.forms_live_camera_preview') }}"
                   style="display:block;width:100%;max-width:24rem;border-radius:0.5rem;background:#000;{{ $field->getFacingMode() === 'user' ? 'transform:scaleX(-1)' : '' }}"></video>
            <div style="display:flex;gap:0.5rem;margin-top:0.75rem">
                <button type="button" class="arch-button" data-variant="solid" data-color="primary" data-size="md" x-on:click="capture()">{{ __('architect::architect.forms_take_photo') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="md" x-on:click="stop()">{{ __('architect::architect.forms_stop') }}</button>
            </div>
        </div>

        <div x-show="resultUrl && !active" x-cloak style="display:flex;align-items:center;gap:1rem">
            <img :src="resultUrl" alt="{{ __('architect::architect.forms_captured_photo') }}" style="max-width:12rem;max-height:12rem;object-fit:contain;border-radius:0.5rem;border:1px solid var(--arch-color-border)">
            <span style="display:flex;gap:0.5rem;flex-wrap:wrap">
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="retake()">{{ __('architect::architect.forms_retake') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="danger" data-size="sm" x-on:click="remove()">{{ __('architect::architect.forms_remove') }}</button>
            </span>
        </div>

        <div class="arch-progress" x-show="progress !== null" x-cloak role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress ?? 0" aria-label="{{ __('architect::architect.forms_upload_progress') }}" style="margin-top:0.5rem">
            <div class="arch-progress__track"><div class="arch-progress__fill" :style="{ width: (progress ?? 0) + '%' }"></div></div>
        </div>
        <p class="arch-file-upload__error" x-show="error" x-text="error" role="alert"></p>
        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
    </div>
    @include('architect::forms.partials.nested-errors')
</x-architect::field-wrapper>
