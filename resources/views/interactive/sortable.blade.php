@php
    /** @var \Entelechy\Architect\Interactive\Sortable\SortableBuilder $sortable */
    /** @var \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Model> $records */
    /** @var bool $editable */
    $useHandle = $sortable->hasHandle();
@endphp
<div>
    @if ($sortable->getLiveRefresh())
        <div class="mb-2 flex justify-end">
            <x-architect::live-refresh-status :options="$sortable->getLiveRefresh()" name="sortable" />
        </div>
    @endif
<div class="arch-sortable"
     @if (! $editable) data-readonly="true" @endif
     x-data="architectSortable({
        handle: @js($editable && $useHandle ? '[data-sortable-handle]' : null),
        disabled: @js(! $editable),
        onReorder: (ids) => $wire.reorder(ids),
        onFailed: () => $wire.$refresh(),
        messages: @js([
            'moved' => __(':item moved to position :position of :total'),
            'failed' => __(':item could not be moved'),
        ]),
     })">
    <ul class="arch-sortable__list" x-ref="list" role="list" aria-label="{{ $sortable->getAriaLabel() }}">
        @forelse ($records as $record)
            @php($label = $sortable->labelFor($record))
            @php($description = $sortable->descriptionFor($record))
            <li class="arch-sortable__item"
                wire:key="arch-sortable-{{ $record->getKey() }}"
                data-sortable-id="{{ $record->getKey() }}"
                data-sortable-label="{{ $label }}"
                @if ($editable && ! $useHandle) tabindex="0" data-sortable-handle aria-roledescription="{{ __('sortable item') }}" @endif>
                @if ($editable && $useHandle)
                    <button type="button"
                            class="arch-sortable__handle"
                            data-sortable-handle
                            aria-label="{{ __('Reorder :item. Hold Alt and press the up or down arrow to move it.', ['item' => $label]) }}">
                        <i class="fas fa-grip-vertical" aria-hidden="true"></i>
                    </button>
                @endif
                <span class="arch-sortable__body">
                    <span class="arch-sortable__label">{{ $label }}</span>
                    @if ($description !== null)
                        <span class="arch-sortable__description">{{ $description }}</span>
                    @endif
                </span>
            </li>
        @empty
            <li class="arch-sortable__empty">{{ __('Nothing to show.') }}</li>
        @endforelse
    </ul>
    <span class="arch-sr-only" role="status" aria-live="polite" x-ref="status"></span>
</div>
</div>
