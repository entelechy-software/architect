@php
    /** @var \Entelechy\Architect\Forms\Fields\FileUpload $field */
    $maxFiles = method_exists($field, 'getMaxFiles') ? $field->getMaxFiles() : null;
@endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-file-upload"
         x-data="architectFileUpload({
            wireField: @js('formData.'.$field->getName()),
            multiple: @js($field->isMultiple()),
            accept: @js($field->getAccept()),
            maxSizeKb: @js($field->getMaxSizeKb()),
            maxFiles: @js($maxFiles),
            labels: @js([
                'largerThan' => __('architect::architect.forms_larger_than_size_limit', ['size' => ':size']),
                'typeNotAccepted' => __('architect::architect.forms_file_type_not_accepted'),
                'onlyOneFileAllowed' => __('architect::architect.forms_only_one_file_allowed'),
                'onlyFilesAllowed' => __('architect::architect.forms_only_count_files_allowed', ['count' => ':count']),
                'fileUploaded' => __('architect::architect.forms_file_uploaded'),
                'filesUploaded' => __('architect::architect.forms_files_uploaded'),
                'uploadFailed' => __('architect::architect.forms_upload_failed'),
                'removed' => __('architect::architect.forms_removed'),
            ]),
         })">
        <input type="file"
               id="field-{{ $field->getName() }}"
               class="arch-file-upload__input"
               x-ref="input"
               x-on:change="onChange($event)"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               @if ($field->isMultiple()) multiple @endif
               @if ($field->getAccept()) accept="{{ $field->getAccept() }}" @endif>
        {{-- The file list is built by Alpine, so Livewire leaves this region alone; the input above stays
             morphable so server validation can update its invalid state and error description. --}}
        <div wire:ignore
             :data-dragging="dragging"
             x-on:dragenter.prevent="dragging = true"
             x-on:dragover.prevent="dragging = true"
             x-on:dragleave.prevent="onDragLeave($event)"
             x-on:drop.prevent="onDrop($event)">
        <label class="arch-file-upload__dropzone" for="field-{{ $field->getName() }}" x-show="!full">
            <span class="arch-file-upload__text">{{ __('architect::architect.forms_drag_drop_or_click_to_upload') }}</span>
            @if ($field->getAccept())
                <span class="arch-file-upload__hint">{{ $field->getAccept() }}</span>
            @endif
            @if ($field->getMaxSizeKb() !== null)
                <span class="arch-file-upload__hint">{{ __('architect::architect.forms_up_to_size_per_file', ['size' => $field->getMaxSizeKb() >= 1024 ? round($field->getMaxSizeKb() / 1024, 1).' MB' : $field->getMaxSizeKb().' KB']) }}</span>
            @endif
            @if ($maxFiles !== null)
                <span class="arch-file-upload__hint">{{ __('architect::architect.forms_up_to_count_files', ['count' => $maxFiles]) }}</span>
            @endif
        </label>

        <div class="arch-progress"
             x-show="progress !== null"
             x-cloak
             role="progressbar"
             aria-valuemin="0"
             aria-valuemax="100"
             :aria-valuenow="progress ?? 0"
             aria-label="{{ __('architect::architect.forms_upload_progress') }}">
            <div class="arch-progress__track">
                <div class="arch-progress__fill" :style="{ width: (progress ?? 0) + '%' }"></div>
            </div>
            <span class="arch-file-upload__hint" x-text="(progress ?? 0) + '%'"></span>
        </div>

        <ul class="arch-file-upload__list" x-show="entries.length > 0" x-cloak aria-label="{{ __('architect::architect.forms_chosen_files') }}">
            <template x-for="entry in entries" :key="entry.id">
                <li class="arch-file-upload__item" :data-invalid="entry.error ? 'true' : 'false'" :data-uploading="entry.uploading ? 'true' : 'false'">
                    <template x-if="entry.preview">
                        <img class="arch-file-upload__thumb" :src="entry.preview" alt="">
                    </template>
                    <template x-if="!entry.preview">
                        <span class="arch-file-upload__thumb arch-file-upload__thumb--file" aria-hidden="true" x-text="(entry.name.split('.').pop() || @js(__('architect::architect.forms_file'))).slice(0, 4).toUpperCase()"></span>
                    </template>
                    <span class="arch-file-upload__meta">
                        <span class="arch-file-upload__name" x-text="entry.name"></span>
                        <span class="arch-file-upload__size" x-show="!entry.error" x-text="entry.uploading ? @js(__('architect::architect.uploading')) : sizeLabel(entry)"></span>
                        <span class="arch-file-upload__error" x-show="entry.error" x-text="entry.error" role="alert"></span>
                    </span>
                    <button type="button"
                            class="arch-button"
                            data-variant="ghost"
                            data-color="danger"
                            data-size="sm"
                            :aria-label="@js(__('architect::architect.forms_remove')) + ' ' + entry.name"
                            x-on:click="remove(entry)">&times;</button>
                </li>
            </template>
        </ul>

        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
        </div>
    </div>
    @include('architect::forms.partials.nested-errors')
</x-architect::field-wrapper>
