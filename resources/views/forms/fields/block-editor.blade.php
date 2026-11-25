@php
    /** @var \Entelechy\Architect\Forms\Fields\BlockEditor $field */
    // BlockEditor shares Builder's block/structure data model; its only
    // distinguishing feature is drag-to-reorder sections (architectBlockEditor
    // layers native HTML5 drag-and-drop on top of the same row model
    // architectRepeater uses for Repeater/Builder).
@endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-block-editor"
         x-data="architectBlockEditor({ wireField: 'formData.{{ $field->getName() }}' })">
        <template x-for="(row, index) in items" :key="index">
            <div class="arch-block-editor__section"
                 draggable="true"
                 @dragstart="onDragStart(index, $event)"
                 @dragover.prevent
                 @drop="onDrop(index)">
                <div class="arch-block-editor__section-header">
                    <span class="arch-block-editor__handle">::</span>
                    <span class="arch-badge" data-color="primary" data-variant="soft" x-text="row.__type"></span>
                    <button type="button" class="arch-repeater__remove" @click="remove(index)">{{ __('Remove') }}</button>
                </div>

                @foreach ($field->getBlocks() as $block)
                    <div class="arch-block-editor__section-fields" x-show="row.__type === '{{ $block->getName() }}'">
                        @foreach ($block->getStructure() as $subField)
                            <label class="arch-repeater__sub-field">
                                <span class="arch-field__label">{{ method_exists($subField, 'getLabel') ? $subField->getLabel() : '' }}</span>
                                <input type="text"
                                       class="arch-input"
                                       x-model="row.{{ method_exists($subField, 'getName') ? $subField->getName() : '' }}">
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </template>

        <div class="arch-block-editor__add-menu">
            @foreach ($field->getBlocks() as $block)
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm"
                        @click="add({ __type: '{{ $block->getName() }}' })">
                    {{ __('Add') }} {{ $block->getLabel() }}
                </button>
            @endforeach
        </div>
    </div>
    @php($rowErrors = collect($errors->get('formData.'.$field->getName().'.*'))->flatten()->unique()->values())
    @if ($rowErrors->isNotEmpty())
        <ul class="arch-field__error" role="alert">
            @foreach ($rowErrors as $rowError)
                <li>{{ $rowError }}</li>
            @endforeach
        </ul>
    @endif
</x-architect::field-wrapper>
