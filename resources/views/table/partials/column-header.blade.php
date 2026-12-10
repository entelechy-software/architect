<th
    @if (($rowspan ?? 1) > 1)
        rowspan="{{ $rowspan }}"
    @endif
    @class([
        'cursor-pointer' => $column->isSortable(),
        'arch-table-column--fixed-start' => $column->getFixedPosition() === 'start',
        'arch-table-column--fixed-end' => $column->getFixedPosition() === 'end',
    ])
    @if ($column->getFixedPosition() !== null)
        data-arch-fixed-column="{{ $column->getKey() }}"
    @endif
    scope="col"
    aria-sort="{{ $sortColumn === $column->getKey() ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}"
    x-show="!isColHidden(@js($column->getKey()))"
>
    @if ($column->isSortable())
        <button
            type="button"
            class="arch-btn arch-btn-link p-0 no-underline font-bold"
            wire:click="toggleSort(@js($column->getKey()))"
        >
            {{ $column->getLabel() }}
            @if ($sortColumn === $column->getKey())
                <i class="fas fa-chevron-{{ $sortDirection === 'asc' ? 'up' : 'down' }} me-1 text-sm" aria-hidden="true"></i>
            @else
                <i class="fas fa-sort me-1 text-sm text-gray-500 dark:text-gray-400" aria-hidden="true"></i>
            @endif
        </button>
    @else
        {{ $column->getLabel() }}
    @endif
    @if ($column->getTooltip() !== null)
        <i
            class="fas fa-circle-info ms-1 text-xs text-gray-600 dark:text-gray-400 cursor-help"
            title="{{ $column->getTooltip() }}"
            aria-hidden="true"
        ></i>
    @endif
</th>
