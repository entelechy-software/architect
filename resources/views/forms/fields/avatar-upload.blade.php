@php
    /** @var \Entelechy\Architect\Forms\Fields\AvatarUploadField $field */
    $size = $field->getSize();
@endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-avatar-upload"
         wire:ignore
         style="display:flex;align-items:center;gap:1rem"
         x-data="architectFileUpload({
            wireField: @js('formData.'.$field->getName()),
            multiple: false,
            accept: @js($field->getAccept()),
            maxSizeKb: @js($field->getMaxSizeKb()),
            labels: @js([
                'fileUploaded' => __('architect::architect.forms_photo_uploaded_status'),
                'uploadFailed' => __('architect::architect.forms_upload_failed'),
                'removed' => __('architect::architect.forms_removed'),
            ]),
         })"
         :data-dragging="dragging"
         x-on:dragenter.prevent="dragging = true"
         x-on:dragover.prevent="dragging = true"
         x-on:dragleave.prevent="onDragLeave($event)"
         x-on:drop.prevent="onDrop($event)">
        <span class="arch-avatar-upload__preview"
              style="flex:none;width:{{ $size }}px;height:{{ $size }}px;border-radius:9999px;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;background:var(--arch-color-surface-alt);border:2px dashed var(--arch-color-border)"
              :style="dragging ? { borderColor: 'var(--arch-color-primary)' } : {}">
            <template x-if="entries.find((e) => !e.error)?.preview">
                <img :src="entries.find((e) => !e.error).preview" alt="{{ __('architect::architect.forms_avatar_preview') }}" style="width:100%;height:100%;object-fit:cover">
            </template>
            <template x-if="!entries.find((e) => !e.error)?.preview">
                <span aria-hidden="true" style="font-size:{{ max(12, (int) round($size / 3)) }}px;color:var(--arch-color-text-muted)">&#9786;</span>
            </template>
        </span>
        <span style="display:flex;flex-direction:column;gap:0.5rem;min-width:0">
            <span style="display:flex;gap:0.5rem;flex-wrap:wrap">
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="browse()"
                        x-text="entries.find((e) => !e.error) ? @js(__('architect::architect.forms_change')) : @js(__('architect::architect.forms_choose_photo'))">{{ __('architect::architect.forms_choose_photo') }}</button>
                <button type="button" class="arch-button" data-variant="ghost" data-color="danger" data-size="sm"
                        x-show="entries.find((e) => !e.error)" x-cloak x-on:click="remove(entries.find((e) => !e.error))">{{ __('architect::architect.forms_remove') }}</button>
            </span>
            <span class="arch-file-upload__hint" x-show="entries.length === 0">{{ __('architect::architect.forms_drop_an_image_here_or_choose_one') }}</span>
            <span class="arch-file-upload__hint" x-show="entries.some((e) => e.uploading)">{{ __('architect::architect.uploading') }}</span>
            <span class="arch-file-upload__error" x-show="entries.find((e) => e.error)" x-text="entries.find((e) => e.error)?.error" role="alert"></span>
        </span>
        <input type="file" id="field-{{ $field->getName() }}" class="arch-file-upload__input" x-ref="input" accept="{{ $field->getAccept() }}" x-on:change="onChange($event)">
        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
    </div>
</x-architect::field-wrapper>
