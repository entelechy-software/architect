@php
    /** Errors for the items inside an array field (`formData.{name}.*`): repeater rows, builder blocks, uploaded files. */
    $nestedErrors = collect($errors->get('formData.'.$field->getName().'.*'))->flatten()->unique()->values();
@endphp
@if ($nestedErrors->isNotEmpty())
    <ul class="arch-field__error" role="alert">
        @foreach ($nestedErrors as $nestedError)
            <li>{{ $nestedError }}</li>
        @endforeach
    </ul>
@endif
