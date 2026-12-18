@props(['field'])
@php
    /** @var \Entelechy\Architect\Forms\Fields\Field $field */
    $suffix = method_exists($field, 'getSuffix') ? $field->getSuffix() : null;
@endphp
{{-- Wraps a field's input in an input group with the field's suffix text after it, then adds its append() text after
     that (see field-append). With neither the input renders as it is. Their ids are in the input's aria-describedby
     (see forms.partials.field-accessibility). --}}
<x-architect::field-append :field="$field">
@if ($suffix === null)
{{ $slot }}
@else
<x-architect::input-group :invalid="$errors->has('formData.'.$field->getName())">
    {{ $slot }}
    <x-slot:suffix><span id="field-{{ $field->getName() }}-suffix">{{ $suffix }}</span></x-slot:suffix>
</x-architect::input-group>
@endif
</x-architect::field-append>
