@php /** @var \Entelechy\Architect\Forms\Fields\RulesWorkflowBuilderField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-rules-workflow-builder"
         wire:ignore
         x-data="architectRulesWorkflowBuilder({
            wireField: @js('formData.'.$field->getName()),
            availableNodeTypes: @js($field->getAvailableNodeTypes()),
            messages: @js([
                'addNodes' => __('architect::architect.forms_add_at_least_two_nodes_to_connect_them'),
                'allConnected' => __('architect::architect.forms_every_pair_of_nodes_is_already_connected'),
                'remove' => __('architect::architect.forms_remove'),
                'nodeType' => __('architect::architect.forms_node_type'),
                'nodeConfiguration' => __('architect::architect.forms_node_configuration'),
                'fromNode' => __('architect::architect.forms_from_node'),
                'toNode' => __('architect::architect.forms_to_node'),
            ]),
         })">
        <div class="arch-rules-workflow-builder__nodes" x-ref="nodes"></div>
        <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="addNode()">{{ __('architect::architect.forms_add_node') }}</button>

        <div class="arch-rules-workflow-builder__edges" x-ref="edges"></div>
        <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="addEdge()" :disabled="!canAddEdge" aria-describedby="field-{{ $field->getName() }}-edge-hint">{{ __('architect::architect.forms_add_edge') }}</button>
        <p id="field-{{ $field->getName() }}-edge-hint" class="arch-field__hint" role="status" x-show="!canAddEdge" x-text="edgeHint"></p>
    </div>
</x-architect::field-wrapper>
