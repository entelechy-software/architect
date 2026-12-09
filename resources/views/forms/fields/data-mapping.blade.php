@php /** @var \Entelechy\Architect\Forms\Fields\DataMappingField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-data-mapping"
         wire:ignore
         x-data="architectDataMapping({
            wireField: @js('formData.'.$field->getName()),
            sourceFields: @js($field->getSourceFields()),
            destinationFields: @js($field->getDestinationFields()),
            labels: @js([
                'transform' => __('architect::architect.forms_transform_optional'),
                'remove' => __('architect::architect.forms_remove'),
            ]),
         })">
        <div x-ref="rows"></div>
        <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="addRow()">{{ __('architect::architect.forms_add_mapping') }}</button>
    </div>
</x-architect::field-wrapper>
