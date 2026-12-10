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
                'groupOperator' => __('architect::architect.forms_group_operator'),
                'field' => __('architect::architect.forms_field'),
                'operator' => __('architect::architect.forms_operator'),
                'value' => __('architect::architect.forms_value'),
            ]),
         })">
        <div x-ref="groups"></div>
    </div>
</x-architect::field-wrapper>
