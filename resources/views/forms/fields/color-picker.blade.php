@php /** @var \Entelechy\Architect\Forms\Fields\ColorPicker $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-color-picker"
         x-data="architectColorPicker({
            wireField: @js('formData.'.$field->getName()),
            format: @js($field->getFormat()),
            withAlpha: {{ $field->getWithAlpha() ? 'true' : 'false' }},
         })">
        <button type="button"
                class="arch-color-picker__swatch"
                :style="{ backgroundColor: value }"
                aria-label="{{ __('architect::architect.forms_choose_a_color') }}"
                @click="openPicker()"></button>
        <input type="text" id="field-{{ $field->getName() }}" class="arch-input"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               x-model="value" placeholder="{{ $field->getFormat() === 'hex' ? '#0ea5e9' : $field->getFormat() }}">
        <input type="color" class="arch-color-picker__native" x-ref="native"
               :value="/^#[0-9a-f]{6}$/i.test(value) ? value : '#000000'"
               @input="pick($event.target.value)" aria-label="{{ __('architect::architect.forms_choose_a_color') }}">
    </div>
</x-architect::field-wrapper>
