@php
    /** @var \Entelechy\Architect\Interactive\Treeview\TreeviewBuilder $tree */
    /** @var list<array<string, mixed>> $nodes */
    $firstFocusable = collect($nodes)->first(fn ($node) => $node['selected'] && $node['visible'])['id'] ?? collect($nodes)->first()['id'] ?? null;
@endphp
{{-- wire:ignore: expanded and selected state live in the browser, so a re-render must not reset them. --}}
<div class="arch-treeview"
     wire:ignore
     x-data="architectTreeview({
        name: @js($tree->getName()),
        serverSelect: @js($tree->hasSelectHandler()),
        onSelect: (id) => $wire.select(id),
        messages: @js([
            'count' => __('architect::architect.treeview_visible_count'),
            'empty' => __('architect::architect.treeview_empty'),
        ]),
     })">
    @if ($tree->hasControls() && $nodes !== [])
        <div class="arch-treeview__controls">
            <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="sm" x-on:click="expandAll()">{{ __('Expand all') }}</button>
            <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="sm" x-on:click="collapseAll()">{{ __('Collapse all') }}</button>
        </div>
    @endif
    @if ($nodes === [])
        <p class="arch-treeview__empty">{{ __('architect::architect.treeview_empty') }}</p>
    @else
        <ul class="arch-treeview__list" role="tree" aria-label="{{ $tree->getAriaLabel() }}" x-ref="tree">
            @foreach ($nodes as $node)
                <li class="arch-treeview__item"
                    role="treeitem"
                    data-tree-id="{{ $node['id'] }}"
                    @if ($node['parent'] !== null) data-tree-parent="{{ $node['parent'] }}" @endif
                    data-tree-label="{{ $node['label'] }}"
                    aria-level="{{ $node['depth'] + 1 }}"
                    aria-posinset="{{ $node['position'] }}"
                    aria-setsize="{{ $node['size'] }}"
                    @if ($node['hasChildren']) aria-expanded="{{ $node['expanded'] ? 'true' : 'false' }}" @endif
                    aria-selected="{{ $node['selected'] ? 'true' : 'false' }}"
                    tabindex="{{ $node['id'] === $firstFocusable ? '0' : '-1' }}"
                    style="--arch-tree-depth: {{ $node['depth'] }}"
                    @if (! $node['visible']) hidden @endif>
                    <span class="arch-treeview__row">
                        @if ($node['hasChildren'])
                            <span class="arch-treeview__toggle" data-tree-toggle aria-hidden="true"><i class="fas fa-chevron-right"></i></span>
                        @else
                            <span class="arch-treeview__spacer" aria-hidden="true"></span>
                        @endif
                        @if ($node['icon'] !== null)
                            <i class="arch-treeview__icon {{ $node['icon'] }}" aria-hidden="true"></i>
                        @endif
                        <span class="arch-treeview__label">{{ $node['label'] }}</span>
                        @if ($node['badge'] !== null)
                            <span class="arch-treeview__badge">{{ $node['badge'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    <span class="arch-sr-only" role="status" aria-live="polite" x-ref="status"></span>
</div>
