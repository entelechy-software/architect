<div class="arch-button-group" role="radiogroup" aria-labelledby="field-{{ $field->getName() }}-label"
     @include('architect::forms.partials.field-accessibility', ['field' => $field])>
    @foreach ($field->getOptions($get) as $value => $label)
        <label class="arch-button-group__option">
            <input type="radio"
                   name="formData.{{ $field->getName() }}"
                   value="{{ $value }}"
                   wire:model="formData.{{ $field->getName() }}">
            <span class="arch-button">{{ $label }}</span>
        </label>
    @endforeach
</div>
