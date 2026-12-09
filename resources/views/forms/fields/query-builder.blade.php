@php /** @var \Entelechy\Architect\Forms\Fields\QueryBuilderField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-query-builder"
         wire:ignore
         x-data="architectQueryBuilder({
            wireField: @js('formData.'.$field->getName()),
            availableFields: @js($field->getAvailableFields()),
            labels: @js([
                'addCondition' => __('architect::architect.forms_add_condition'),
                'addGroup' => __('architect::architect.forms_add_group'),
                'remove' => __('architect::architect.forms_remove'),
            ]),
         })">
        <div x-ref="groups"></div>
    </div>
</x-architect::field-wrapper>
