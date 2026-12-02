@php /** @var \Entelechy\Architect\Forms\Fields\OtpField $field */ @endphp
<x-architect::field-wrapper :field="$field" :group="$field->isSegmented()">
    @if ($field->isSegmented())
        @include('architect::forms.partials.otp-segmented', ['field' => $field])
    @else
    <input type="text"
           id="field-{{ $field->getName() }}"
           class="arch-input arch-input--otp"
           inputmode="numeric"
           autocomplete="one-time-code"
           maxlength="{{ $field->getLength() }}"
           pattern="\d*"
           @include('architect::forms.partials.field-accessibility', ['field' => $field])
           wire:model="formData.{{ $field->getName() }}">
    @endif
</x-architect::field-wrapper>
