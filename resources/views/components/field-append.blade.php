@props(['field'])
@php
    /** @var \Entelechy\Architect\Forms\Fields\Field $field */
    $append = method_exists($field, 'getAppend') ? $field->getAppend() : null;
@endphp
{{-- Puts the field's append() text after its control, outside the border, on the same line. With no appended text the
     control renders as it is. The text's id is in the input's aria-describedby (see forms.partials.field-accessibility). --}}
@if ($append === null)
{{ $slot }}
@else
<div class="arch-field__inline">
    {{ $slot }}
    <span id="field-{{ $field->getName() }}-append" class="arch-field__append">{{ $append }}</span>
</div>
@endif
