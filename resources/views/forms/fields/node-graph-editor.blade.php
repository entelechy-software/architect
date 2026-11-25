@php /** @var \Entelechy\Architect\Forms\Fields\NodeGraphEditorField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-node-graph-editor"
         wire:ignore
         x-data="architectNodeGraphEditor({ wireField: @js('formData.'.$field->getName()), availableNodeTypes: @js($field->getAvailableNodeTypes()) })">
        <div class="arch-node-graph-editor__toolbar">
            <select class="arch-select" x-ref="nodeType">
                @foreach ($field->getAvailableNodeTypes() as $type)
                    <option value="{{ $type }}">{{ $type }}</option>
                @endforeach
            </select>
            <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" x-on:click="addNode($refs.nodeType.value)">{{ __('Add node') }}</button>
            <span class="arch-field__hint" x-show="pendingConnection" x-cloak>{{ __('Click a target node (or focus it and press Enter) to connect…') }}</span>
        </div>
        <div class="arch-node-graph-editor__canvas" x-ref="canvas">
            <svg class="arch-node-graph-editor__edges" x-ref="svg" aria-hidden="true"></svg>
        </div>
        <ul x-ref="edgeList" aria-label="{{ __('Connections') }}" hidden style="list-style:none;margin:0.5rem 0 0;padding:0;flex-wrap:wrap;gap:0.25rem 1rem"></ul>
        <span x-ref="status" role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap"></span>
    </div>
</x-architect::field-wrapper>
