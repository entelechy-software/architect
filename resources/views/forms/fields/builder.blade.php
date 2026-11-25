@php
    /** @var \Entelechy\Architect\Forms\Fields\Builder $field */
    // NOTE: see repeater.blade.php — block sub-fields use the same minimal
    // inline input switch pending Phase 8 nested-structure support.
    $blockOptions = collect($field->getBlocks())->mapWithKeys(fn ($block) => [$block->getName() => $block->getLabel()]);
@endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-builder"
         x-data="architectRepeater({ wireField: @js('formData.'.$field->getName()) })">
        <template x-for="(row, index) in items" :key="index">
            <div class="arch-builder__block arch-repeater__row" x-on:keydown="onRowKey($event, index)">
                <div class="arch-builder__block-header">
                    <span class="arch-badge" data-color="primary" data-variant="soft" x-text="row.__type"></span>
                    <span class="arch-repeater__row-actions">
                        <button type="button" class="arch-repeater__action" data-action="up" aria-label="{{ __('Move up') }}" title="{{ __('Move up') }}" :disabled="!canMove(index, -1)" @click="move(index, -1)">&#8593;</button>
                        <button type="button" class="arch-repeater__action" data-action="down" aria-label="{{ __('Move down') }}" title="{{ __('Move down') }}" :disabled="!canMove(index, 1)" @click="move(index, 1)">&#8595;</button>
                        <button type="button" class="arch-repeater__action" data-action="duplicate" :disabled="!canDuplicate()" @click="duplicate(index)">{{ __('Duplicate') }}</button>
                        <button type="button" class="arch-repeater__action arch-repeater__remove" data-action="remove" @click="remove(index)">{{ __('Remove') }}</button>
                    </span>
                </div>

                @foreach ($field->getBlocks() as $block)
                    <div class="arch-builder__block-fields" x-show="row.__type === @js($block->getName())">
                        @foreach ($block->getStructure() as $subField)
                            @include('architect::forms.partials.row-input', ['subField' => $subField])
                        @endforeach
                    </div>
                @endforeach
            </div>
        </template>

        <div class="arch-builder__add-menu">
            @foreach ($field->getBlocks() as $block)
                <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm"
                        @click="add({ __type: @js($block->getName()) })">
                    {{ __('Add') }} {{ $block->getLabel() }}
                </button>
            @endforeach
        </div>
    </div>
    @include('architect::forms.partials.nested-errors')
</x-architect::field-wrapper>
