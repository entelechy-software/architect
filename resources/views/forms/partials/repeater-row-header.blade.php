@php
    /**
     * Heading and action buttons for one Repeater row. Expects the Alpine scope of architectRepeater /
     * architectRowRepeater (items, canRemove(), canMove(), canDuplicate(), move(), duplicate(), remove()).
     *
     * @var \Entelechy\Architect\Forms\Fields\Repeater $repeater
     * @var string $rowVar
     * @var string $indexVar
     */
@endphp
<div class="arch-repeater__row-header">
    @if ($repeater->getItemLabel() !== null)
        <span class="arch-repeater__row-title" x-text="rowLabel({{ $rowVar }}, {{ $indexVar }})"></span>
    @endif
    <span class="arch-repeater__row-actions">
        @if ($repeater->isReorderable())
            <button type="button" class="arch-repeater__action" data-action="up" aria-label="{{ __('architect::architect.forms_move_up') }}" title="{{ __('architect::architect.forms_move_up') }}"
                    :disabled="!canMove({{ $indexVar }}, -1)" @click="move({{ $indexVar }}, -1)">&#8593;</button>
            <button type="button" class="arch-repeater__action" data-action="down" aria-label="{{ __('architect::architect.forms_move_down') }}" title="{{ __('architect::architect.forms_move_down') }}"
                    :disabled="!canMove({{ $indexVar }}, 1)" @click="move({{ $indexVar }}, 1)">&#8595;</button>
        @endif
        @if ($repeater->isDuplicable())
            <button type="button" class="arch-repeater__action" data-action="duplicate" :disabled="!canDuplicate()" @click="duplicate({{ $indexVar }})">{{ __('architect::architect.forms_duplicate') }}</button>
        @endif
        <button type="button" class="arch-repeater__action arch-repeater__remove" data-action="remove" :disabled="!canRemove()" @click="remove({{ $indexVar }})">{{ __('architect::architect.forms_remove') }}</button>
    </span>
</div>
