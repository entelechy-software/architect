@php
    /** @var \Entelechy\Architect\Forms\Fields\SuggestTextField $field */
@endphp
<x-architect::field-wrapper :field="$field">
    @include('architect::forms.partials.suggest-text-control', [
        'field' => $field,
        'get' => $get,
        'controlId' => 'field-'.$field->getName(),
        'valueBinding' => '$wire.entangle('.\Illuminate\Support\Js::from('formData.'.$field->getName())->toHtml().')',
    ])
</x-architect::field-wrapper>
