@php
    /** @var \Entelechy\Architect\Forms\Fields\SignaturePadField $field */
    $locked = $field->isDisabled($get) || $field->isReadOnly($get);
@endphp
<x-architect::field-wrapper :field="$field" group>
    <div class="arch-signature-pad"
         data-locked="{{ $locked ? 'true' : 'false' }}"
         wire:ignore
         x-data="architectSignaturePad({
            wireField: @js('formData.'.$field->getName()),
            width: @js($field->getWidth()),
            height: @js($field->getHeight()),
            penColor: @js($field->getPenColor()),
            backgroundColor: @js($field->getBackgroundColor()),
            strokeWidth: @js($field->getStrokeWidth()),
            maxBytes: @js($field->getMaxBytes()),
            locked: @js($locked),
            labels: @js([
                'captured' => __('architect::architect.forms_signature_captured'),
                'cleared' => __('architect::architect.forms_signature_cleared'),
                'undone' => __('architect::architect.forms_signature_undone'),
                'restored' => __('architect::architect.forms_signature_restored'),
                'unsupported' => __('architect::architect.forms_signature_unsupported'),
                'loadFailed' => __('architect::architect.forms_signature_load_failed'),
                'tooLarge' => __('architect::architect.forms_signature_too_large', [
                    'attribute' => $field->getLabel(),
                    'max' => $field->getMaxBytes(),
                ]),
            ]),
         })"
         x-bind:data-has-value="hasValue ? 'true' : 'false'">
        <p id="field-{{ $field->getName() }}-signature-instructions" class="arch-signature-pad__instructions">
            {{ __('architect::architect.forms_signature_instructions') }}
        </p>
        <div class="arch-signature-pad__frame" style="max-width: {{ $field->getWidth() }}px">
            <canvas id="field-{{ $field->getName() }}"
                    x-ref="canvas"
                    class="arch-signature-pad__canvas"
                    width="{{ $field->getWidth() }}"
                    height="{{ $field->getHeight() }}"
                    tabindex="{{ $locked ? -1 : 0 }}"
                    role="img"
                    aria-labelledby="field-{{ $field->getName() }}-label"
                    aria-readonly="{{ $locked ? 'true' : 'false' }}"
                    aria-disabled="{{ $locked ? 'true' : 'false' }}"
                    @include('architect::forms.partials.field-accessibility', [
                        'field' => $field,
                        'extraDescriptionIds' => [
                            'field-'.$field->getName().'-signature-instructions',
                            'field-'.$field->getName().'-signature-client-error',
                        ],
                    ])
                    draggable="false"
                    x-on:pointerdown="start($event)"
                    x-on:pointermove="move($event)"
                    x-on:pointerup="finish($event)"
                    x-on:pointercancel="cancel($event)"
                    x-on:lostpointercapture="cancel($event)"></canvas>
        </div>
        <div class="arch-signature-pad__actions">
            <button type="button"
                    class="arch-button"
                    data-variant="outline"
                    data-color="secondary"
                    data-size="sm"
                    x-bind:disabled="locked || !canUndo"
                    aria-label="{{ __('architect::architect.forms_signature_undo') }}"
                    x-on:click="undo()">
                {{ __('architect::architect.forms_signature_undo') }}
            </button>
            <button type="button"
                    class="arch-button"
                    data-variant="ghost"
                    data-color="danger"
                    data-size="sm"
                    x-bind:disabled="locked || !hasValue"
                    aria-label="{{ __('architect::architect.forms_signature_clear') }}"
                    x-on:click="clear()">
                {{ __('architect::architect.forms_signature_clear') }}
            </button>
        </div>
        <p id="field-{{ $field->getName() }}-signature-client-error"
           class="arch-signature-pad__error"
           role="alert"
           x-cloak
           x-show="error"
           x-text="error"></p>
        <span class="arch-sr-only" role="status" aria-live="polite" x-text="status"></span>
    </div>
</x-architect::field-wrapper>
