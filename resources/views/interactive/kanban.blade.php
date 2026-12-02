@php
    /** @var \Entelechy\Architect\Interactive\Kanban\KanbanBuilder $kanban */
    /** @var list<array{value: string, label: string, records: \Illuminate\Support\Collection}> $board */
    /** @var bool $editable */
@endphp
<div>
    @if ($kanban->getLiveRefresh())
        <div class="mb-2 flex justify-end">
            <x-architect::live-refresh-status :options="$kanban->getLiveRefresh()" name="kanban" />
        </div>
    @endif
<div class="arch-kanban"
     @if (! $editable) data-readonly="true" @endif
     role="group"
     aria-label="{{ $kanban->getAriaLabel() }}"
     x-data="architectKanban({
        group: @js('arch-kanban-'.$this->getId()),
        disabled: @js(! $editable),
        reorder: @js($kanban->getOrderColumn() !== null),
        directionAwareKeyboard: @js($kanban->hasDirectionAwareKeyboard()),
        onMove: (id, column, index) => $wire.move(id, column, index),
        onFailed: () => $wire.$refresh(),
        messages: @js([
            'moved' => __(':item moved to :column, position :position of :total'),
            'failed' => __('The card could not be moved'),
        ]),
     })">
    @foreach ($board as $column)
        <section class="arch-kanban__column" data-kanban-column="{{ $column['value'] }}" data-title="{{ $column['label'] }}" wire:key="arch-kanban-column-{{ $column['value'] }}">
            <header class="arch-kanban__header">
                <h4 class="arch-kanban__title">{{ $column['label'] }}</h4>
                <span class="arch-kanban__count" data-kanban-count>{{ $column['records']->count() }}</span>
            </header>
            <div class="arch-kanban__cards" data-kanban-cards="{{ $column['value'] }}" role="list" aria-label="{{ $column['label'] }}">
                @foreach ($column['records'] as $record)
                    @php($title = $kanban->titleFor($record))
                    @php($subtitle = $kanban->subtitleFor($record))
                    <div class="arch-kanban__card"
                         wire:key="arch-kanban-card-{{ $record->getKey() }}"
                         data-kanban-id="{{ $record->getKey() }}"
                         data-kanban-label="{{ $title }}"
                         role="listitem"
                         @if ($editable) tabindex="0" aria-description="{{ __('Press Alt and an arrow key to move this card between columns or within its column.') }}" @endif>
                        <span class="arch-kanban__card-title">{{ $title }}</span>
                        @if ($subtitle !== null)
                            <span class="arch-kanban__card-subtitle">{{ $subtitle }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="arch-kanban__empty">{{ __('No cards') }}</p>
        </section>
    @endforeach
    <span class="arch-sr-only" role="status" aria-live="polite" x-ref="status"></span>
</div>
</div>
