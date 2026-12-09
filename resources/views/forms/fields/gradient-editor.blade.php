@php /** @var \Entelechy\Architect\Forms\Fields\GradientEditorField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-gradient-editor"
         wire:ignore
         x-data="architectGradientEditor({
            wireField: @js('formData.'.$field->getName()),
            labels: @js([
                'stopColor' => __('architect::architect.forms_gradient_stop_color', ['number' => ':number']),
                'stopPosition' => __('architect::architect.forms_gradient_stop_position', ['number' => ':number']),
                'removeStop' => __('architect::architect.forms_remove_gradient_stop', ['number' => ':number']),
            ]),
         })">
        <div class="arch-gradient-editor__preview" x-ref="preview"></div>
        <label class="arch-gradient-editor__angle">
            {{ __('architect::architect.forms_angle') }}
            <input type="range" min="0" max="360" x-ref="angle" x-on:input="onAngleInput($event.target.value)">
        </label>
        <div class="arch-gradient-editor__stops" x-ref="stops"></div>
        <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="addStop()">{{ __('architect::architect.forms_add_stop') }}</button>
    </div>
</x-architect::field-wrapper>
