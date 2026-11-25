@php /** @var \Entelechy\Architect\Forms\Fields\PasswordStrengthField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-password-strength"
         wire:ignore
         x-data="architectPasswordStrength({
            wireField: @js('formData.'.$field->getName()),
            confirmationField: @js($field->isConfirmationRequired() ? 'formData.'.$field->getName().'_confirmation' : null),
            minLength: {{ $field->getMinLength() }},
            labels: @js(['show' => __('Show'), 'hide' => __('Hide')]),
         })">
        <div style="display:flex;align-items:center;gap:0.5rem">
            <input type="password"
                   :type="revealed ? 'text' : 'password'"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   style="flex:1;min-width:0"
                   autocomplete="new-password"
                   x-ref="input"
                   x-on:input="onInput($event.target.value)">
            @if ($field->hasShowToggle())
                <button type="button"
                        class="arch-button"
                        data-variant="ghost"
                        data-color="secondary"
                        data-size="sm"
                        :aria-pressed="revealed ? 'true' : 'false'"
                        :aria-label="revealed ? @js(__('Hide password')) : @js(__('Show password'))"
                        aria-controls="field-{{ $field->getName() }}"
                        x-text="revealed ? labels.hide : labels.show"
                        x-on:click="toggleReveal()">{{ __('Show') }}</button>
            @endif
        </div>
        <div class="arch-password-strength__meter" x-ref="meter"></div>
        <p class="arch-password-strength__label" x-show="label !== ''" x-text="label"></p>
        @if ($field->isConfirmationRequired())
            <input :type="revealed ? 'text' : 'password'"
                   type="password"
                   class="arch-input"
                   style="margin-top:0.5rem"
                   autocomplete="new-password"
                   placeholder="{{ __('Confirm password') }}"
                   aria-label="{{ __('Confirm password') }}"
                   x-ref="confirm"
                   x-on:input="onConfirmInput($event.target.value)">
        @endif
    </div>
</x-architect::field-wrapper>
