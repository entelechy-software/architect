@php
    $field->getTimeStep();
    $explicitClock = $field->getDisplayFormat() !== 'native';
    $formatId = 'field-'.$field->getName().'-clock-format';
@endphp
@if ($explicitClock)
    <span class="arch-clock-input" x-data="architectClockInput(@js($field->getDisplayFormat()), @js($field->hasSeconds()))"
          x-modelable="value" x-model="{{ $clockModel }}">
        <input type="text" id="{{ $clockId }}" name="{{ $clockName }}" class="arch-input" x-bind:value="text"
               x-on:focus="editing = true" x-on:input="input($event.target.value)" x-on:blur="blur()"
               @isset($clockLabel) aria-label="{{ $clockLabel }}" @endisset
               @required($field->isRequired()) @disabled($field->isDisabled($get))
               @include('architect::forms.partials.field-accessibility', ['field' => $field, 'extraDescriptionIds' => [$formatId]])>
    </span>
@else
    <input type="time" id="{{ $clockId }}" name="{{ $clockName }}" class="arch-input"
           @isset($clockWireModel) wire:model="{{ $clockWireModel }}" @else x-model="{{ $clockModel }}" @endisset
           @isset($clockLabel) aria-label="{{ $clockLabel }}" @endisset
           step="{{ $field->getTimeStep() }}"
           @if ($field->getMinTime() !== null) min="{{ $field->getMinTime() }}" @endif
           @if ($field->getMaxTime() !== null) max="{{ $field->getMaxTime() }}" @endif
           @required($field->isRequired()) @disabled($field->isDisabled($get))
           @include('architect::forms.partials.field-accessibility', ['field' => $field])>
@endif
