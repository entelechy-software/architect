@php /** @var \Entelechy\Architect\Forms\Fields\OtpField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    @if ($field->isSegmented())
        <div class="arch-otp"
             role="group"
             aria-label="{{ $field->getLabel() }}"
             wire:ignore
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
                       @if ($i === 0) id="field-{{ $field->getName() }}" @endif
                       class="arch-input arch-input--otp-digit"
                       style="width:2.75rem;flex:none;padding-left:0;padding-right:0;text-align:center"
                       inputmode="numeric"
                       autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                       pattern="\d"
                       data-otp-index="{{ $i }}"
                       aria-label="{{ __('Digit :number of :total', ['number' => $i + 1, 'total' => $field->getLength()]) }}">
            @endfor
        </div>
    @else
    <input type="text"
           id="field-{{ $field->getName() }}"
           class="arch-input arch-input--otp"
           inputmode="numeric"
           autocomplete="one-time-code"
           maxlength="{{ $field->getLength() }}"
           pattern="\d*"
           wire:model="formData.{{ $field->getName() }}">
    @endif
</x-architect::field-wrapper>
