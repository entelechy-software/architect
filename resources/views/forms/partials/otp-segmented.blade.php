<div class="arch-otp"
     role="group"
     aria-labelledby="field-{{ $field->getName() }}-label"
     @include('architect::forms.partials.field-accessibility', ['field' => $field, 'includeRequired' => false])
     style="display:flex;gap:0.5rem"
     x-data="architectOtp({
        wireField: @js('formData.'.$field->getName()),
        length: {{ $field->getLength() }},
        submitOnComplete: @js($field->shouldSubmitOnComplete()),
     })"
     x-on:input="onInput($event)"
     x-on:keydown="onKey($event)"
     x-on:paste="onPaste($event)"
     x-on:focusin="$event.target.select?.()">
    @for ($i = 0; $i < $field->getLength(); $i++)
        <input type="text"
               wire:ignore
               id="{{ $i === 0 ? 'field-'.$field->getName() : 'field-'.$field->getName().'-digit-'.$i }}"
               class="arch-input arch-input--otp-digit"
               style="width:2.75rem;flex:none;padding-inline:0;text-align:center"
               inputmode="numeric"
               autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
               pattern="\d"
               data-otp-index="{{ $i }}"
               aria-label="{{ __('architect::architect.forms_digit_number_of_total', ['number' => $i + 1, 'total' => $field->getLength()]) }}"
               aria-required="{{ $field->isRequired() ? 'true' : 'false' }}">
    @endfor
</div>
