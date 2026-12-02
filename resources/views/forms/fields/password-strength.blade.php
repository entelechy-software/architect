@php /** @var \Entelechy\Architect\Forms\Fields\PasswordStrengthField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-password-strength"
         x-data="architectPasswordStrength({
            wireField: @js('formData.'.$field->getName()),
            confirmationField: @js($field->isConfirmationRequired() ? 'formData.'.$field->getName().'_confirmation' : null),
            minLength: {{ $field->getMinLength() }},
            labels: @js(['show' => __('Show'), 'hide' => __('Hide')]),
            strengthLabels: @js([__('Very weak'), __('Weak'), __('Fair'), __('Strong'), __('Very strong')]),
            requirements: @js(! $field->isStrengthShown() ? [] : collect($field->getRequirementKeys())->map(fn ($key) => [
                'key' => $key,
                'label' => match ($key) {
                    'length' => __('At least :count characters', ['count' => $field->getMinLength()]),
                    'mixedCase' => __('Upper and lower case letters'),
                    'numbers' => __('A number'),
                    'symbols' => __('A symbol'),
                },
            ])->values()->all()),
         })">
        <div style="display:flex;align-items:center;gap:0.5rem">
            <input type="password"
                   :type="revealed ? 'text' : 'password'"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field])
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
        @if ($field->isStrengthShown())
        <div class="arch-password-strength__meter" x-ref="meter" wire:ignore></div>
        <p class="arch-password-strength__label" x-show="label !== ''" x-text="label"></p>
        <ul class="arch-password-strength__requirements" x-show="checks.length > 0" x-cloak
            style="list-style:none;margin:0.5rem 0 0;padding:0;font-size:0.875rem"
            aria-label="{{ __('Password requirements') }}">
            <template x-for="check in checks" :key="check.key">
                <li :style="{ color: check.met ? '#16a34a' : '#6b7280' }">
                    <span aria-hidden="true" x-text="check.met ? '\u2713' : '\u25CB'"></span>
                    <span x-text="check.label"></span>
                    <span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)" x-text="check.met ? @js(__('met')) : @js(__('not met'))"></span>
                </li>
            </template>
        </ul>
        @endif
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
