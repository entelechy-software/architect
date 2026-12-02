@php /** @var \Entelechy\Architect\Forms\Fields\ButtonGroupField $field */ @endphp
<x-architect::field-wrapper :field="$field" :group="true">
    @include('architect::forms.partials.button-group', ['field' => $field, 'get' => $get])
</x-architect::field-wrapper>
