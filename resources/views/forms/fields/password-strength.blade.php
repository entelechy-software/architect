@php /** @var \Entelechy\Architect\Forms\Fields\PasswordStrengthField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-password-strength"
         x-data="architectPasswordStrength({
            wireField: @js('formData.'.$field->getName()),
            confirmationField: @js($field->isConfirmationRequired() ? 'formData.'.$field->getName().'_confirmation' : null),
            minLength: {{ $field->getMinLength() }},
            labels: @js(['show' => __('architect::architect.forms_show'), 'hide' => __('architect::architect.forms_hide')]),
            strengthLabels: @js([__('architect::architect.forms_very_weak'), __('architect::architect.forms_weak'), __('architect::architect.forms_fair'), __('architect::architect.forms_strong'), __('architect::architect.forms_very_strong')]),
            requirements: @js(! $field->isStrengthShown() ? [] : collect($field->getRequirementKeys())->map(fn ($key) => [
                'key' => $key,
                'label' => match ($key) {
                    'length' => __('architect::architect.forms_at_least_count_characters', ['count' => $field->getMinLength()]),
                    'mixedCase' => __('architect::architect.forms_upper_and_lower_case_letters'),
                    'numbers' => __('architect::architect.forms_a_number'),
                    'symbols' => __('architect::architect.forms_a_symbol'),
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
                        :aria-label="revealed ? @js(__('architect::architect.forms_hide_password')) : @js(__('architect::architect.forms_show_password'))"
                        aria-controls="field-{{ $field->getName() }}"
                        x-text="revealed ? labels.hide : labels.show"
                        x-on:click="toggleReveal()">{{ __('architect::architect.forms_show') }}</button>
            @endif
        </div>
        @if ($field->isStrengthShown())
        <div class="arch-password-strength__meter" x-ref="meter" wire:ignore></div>
        <p class="arch-password-strength__label" x-show="label !== ''" x-text="label"></p>
        <ul class="arch-password-strength__requirements" x-show="checks.length > 0" x-cloak
            style="list-style:none;margin:0.5rem 0 0;padding:0;font-size:0.875rem"
            aria-label="{{ __('architect::architect.forms_password_requirements') }}">
            <template x-for="check in checks" :key="check.key">
                <li :style="{ color: check.met ? '#16a34a' : '#6b7280' }">
                    <span aria-hidden="true" x-text="check.met ? '\u2713' : '\u25CB'"></span>
                    <span x-text="check.label"></span>
                    <span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)" x-text="check.met ? @js(__('architect::architect.forms_met')) : @js(__('architect::architect.forms_not_met'))"></span>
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
                   placeholder="{{ __('architect::architect.forms_confirm_password') }}"
                   aria-label="{{ __('architect::architect.forms_confirm_password') }}"
                   x-ref="confirm"
                   x-on:input="onConfirmInput($event.target.value)">
        @endif
    </div>
</x-architect::field-wrapper>
