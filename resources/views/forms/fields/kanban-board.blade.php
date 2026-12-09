@php /** @var \Entelechy\Architect\Forms\Fields\KanbanBoardField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-kanban-board"
         wire:ignore
         x-data="architectKanbanBoard({
            wireField: @js('formData.'.$field->getName()),
            columns: @js($field->getColumns()),
            items: @js($field->getItems()),
            directionAwareKeyboard: @js($field->hasDirectionAwareKeyboard()),
            messages: @js([
                'instructions' => __('architect::architect.forms_press_alt_and_an_arrow_key_to_move_this_card_between_columns_or_within_its_column'),
                'moved' => __('architect::architect.forms_item_moved_to_column_position_position_of_total'),
            ]),
         })">
        @foreach ($field->getColumns() as $column)
            <div class="arch-kanban-board__column" data-column="{{ $column }}" role="group" aria-label="{{ $column }}">
                <h4>{{ $column }}</h4>
                <div class="arch-kanban-board__items" data-column-items="{{ $column }}" role="list"></div>
            </div>
        @endforeach
        <span x-ref="status" role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap"></span>
    </div>
</x-architect::field-wrapper>
