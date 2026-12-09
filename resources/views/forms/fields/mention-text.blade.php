@php
    /** @var \Entelechy\Architect\Forms\Fields\MentionTextField $field */
    $stored = $get($field->getName());
@endphp
<x-architect::field-wrapper :field="$field">
    @include('architect::forms.partials.mention-text-control', [
        'field' => $field,
        'controlId' => 'field-'.$field->getName(),
        'valueBinding' => '$wire.entangle('.\Illuminate\Support\Js::from('formData.'.$field->getName())->toHtml().')',
        // Server-rendered display text keeps Livewire's DOM morphing in step with the Alpine state.
        'display' => $field->parse(is_string($stored) ? $stored : null)['text'],
    ])
</x-architect::field-wrapper>
