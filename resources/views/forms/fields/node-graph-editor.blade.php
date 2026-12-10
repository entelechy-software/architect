@php /** @var \Entelechy\Architect\Forms\Fields\NodeGraphEditorField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-node-graph-editor"
         wire:ignore
         x-data="architectNodeGraphEditor({
            wireField: @js('formData.'.$field->getName()),
            availableNodeTypes: @js($field->getAvailableNodeTypes()),
            messages: @js([
                'nodeMoved' => __('architect::architect.forms_node_moved_to_coordinates', ['type' => ':type', 'x' => ':x', 'y' => ':y']),
                'connected' => __('architect::architect.forms_connected_from_to', ['from' => ':from', 'to' => ':to']),
                'connecting' => __('architect::architect.forms_connecting_from_instructions', ['type' => ':type']),
                'connectionCancelled' => __('architect::architect.forms_connection_cancelled'),
                'nodeRemoved' => __('architect::architect.forms_node_removed', ['type' => ':type']),
                'connectionRemoved' => __('architect::architect.forms_connection_from_to_removed', ['from' => ':from', 'to' => ':to']),
                'instructions' => __('architect::architect.forms_node_keyboard_instructions'),
                'oneConnection' => __('architect::architect.forms_node_one_connection', ['type' => ':type', 'id' => ':id', 'count' => ':count']),
                'multipleConnections' => __('architect::architect.forms_node_multiple_connections', ['type' => ':type', 'id' => ':id', 'count' => ':count']),
                'remove' => __('architect::architect.forms_remove'),
                'removeConnection' => __('architect::architect.forms_remove_connection_from_to', ['from' => ':from', 'to' => ':to']),
            ]),
         })">
        <div class="arch-node-graph-editor__toolbar">
            <select id="field-{{ $field->getName() }}" class="arch-select" x-ref="nodeType" aria-label="{{ __('architect::architect.forms_node_type') }}">
                @foreach ($field->getAvailableNodeTypes() as $type)
                    <option value="{{ $type }}">{{ $type }}</option>
                @endforeach
            </select>
            <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="addNode($refs.nodeType.value)">{{ __('architect::architect.forms_add_node') }}</button>
            <span class="arch-field__hint" x-show="pendingConnection" x-cloak>{{ __('architect::architect.forms_click_a_target_node_or_focus_it_and_press_enter_to_connect') }}</span>
        </div>
        <div class="arch-node-graph-editor__canvas" x-ref="canvas">
            <svg class="arch-node-graph-editor__edges" x-ref="svg" aria-hidden="true"></svg>
        </div>
        <ul x-ref="edgeList" aria-label="{{ __('architect::architect.forms_connections') }}" hidden style="list-style:none;margin:0.5rem 0 0;padding:0;flex-wrap:wrap;gap:0.25rem 1rem"></ul>
        <span x-ref="status" role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap"></span>
    </div>
</x-architect::field-wrapper>
