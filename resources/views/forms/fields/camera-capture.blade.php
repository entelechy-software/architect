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
                'unsupported' => __('Camera access needs a secure (https) page and a supported browser'),
                'denied' => __('Camera permission was denied'),
                'noCamera' => __('No camera could be started'),
                'live' => __('Camera is on'),
                'failed' => __('The photo could not be captured'),
                'uploaded' => __('Photo uploaded'),
                'uploadFailed' => __('Upload failed'),
                'removed' => __('Photo removed'),
            ]),
         })">
        <div x-show="!active && !resultUrl" style="display:flex;align-items:center;gap:0.75rem">
            <button type="button" id="field-{{ $field->getName() }}" aria-label="{{ __('Start camera') }}" class="arch-button" data-variant="outline" data-color="primary" data-size="md" x-on:click="start()">{{ __('Start camera') }}</button>
            <span class="arch-file-upload__hint">{{ __('Your browser will ask for permission') }}</span>
        </div>

        <div x-show="active" x-cloak>
            <video x-ref="video" autoplay playsinline muted
                   aria-label="{{ __('Live camera preview') }}"
                   style="display:block;width:100%;max-width:24rem;border-radius:0.5rem;background:#000;{{ $field->getFacingMode() === 'user' ? 'transform:scaleX(-1)' : '' }}"></video>
            <div style="display:flex;gap:0.5rem;margin-top:0.75rem">
                <button type="button" class="arch-button" data-variant="solid" data-color="primary" data-size="md" x-on:click="capture()">{{ __('Take photo') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="md" x-on:click="stop()">{{ __('Stop') }}</button>
            </div>
        </div>

        <div x-show="resultUrl && !active" x-cloak style="display:flex;align-items:center;gap:1rem">
            <img :src="resultUrl" alt="{{ __('Captured photo') }}" style="max-width:12rem;max-height:12rem;object-fit:contain;border-radius:0.5rem;border:1px solid var(--arch-color-border)">
            <span style="display:flex;gap:0.5rem;flex-wrap:wrap">
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="retake()">{{ __('Retake') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="danger" data-size="sm" x-on:click="remove()">{{ __('Remove') }}</button>
            </span>
        </div>

        <div class="arch-progress" x-show="progress !== null" x-cloak role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress ?? 0" aria-label="{{ __('Upload progress') }}" style="margin-top:0.5rem">
            <div class="arch-progress__track"><div class="arch-progress__fill" :style="{ width: (progress ?? 0) + '%' }"></div></div>
        </div>
        <p class="arch-file-upload__error" x-show="error" x-text="error" role="alert"></p>
        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
    </div>
    @include('architect::forms.partials.nested-errors')
</x-architect::field-wrapper>
