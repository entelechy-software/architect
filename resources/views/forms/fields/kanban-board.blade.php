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
                'instructions' => __('Press Alt and an arrow key to move this card between columns or within its column.'),
                'moved' => __(':item moved to :column, position :position of :total'),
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
