@php
    $itemData = json_encode($entries, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
@endphp

<section
    id="{{ $feed->getId() }}"
    class="arch-windowed-feed"
    style="--arch-windowed-item-size: {{ $feed->getItemHeight() }}px"
    data-arch-windowed-feed
    data-items="{{ $itemData }}"
    data-has-more="{{ $feed->hasMoreItems() ? 'true' : 'false' }}"
    data-loading="{{ $feed->isLoading() ? 'true' : 'false' }}"
    data-error="{{ $feed->getError() ?? '' }}"
    x-data="architectWindowedFeed({
        direction: @js($feed->getDirection()),
        itemHeight: {{ $feed->getItemHeight() }},
        overscan: {{ $feed->getOverscan() }},
        maxVisibleItems: {{ $feed->getMaxVisibleItems() }},
        loadMoreThreshold: {{ $feed->getLoadMoreThreshold() }},
        reorderable: {{ $feed->isReorderable() ? 'true' : 'false' }},
    })"
    x-init="mount($el)"
    @dragstart="onDragStart($event)"
    @dragover="onDragOver($event)"
    @drop="onDrop($event)"
    @dragend="_draggedKey = null"
>
    <div
        @class([
        'arch-windowed-feed__viewport',
        'arch-windowed-feed__viewport--vertical' => $feed->getDirection() === 'vertical',
        'arch-windowed-feed__viewport--horizontal' => $feed->getDirection() === 'horizontal',
        ])
        role="list"
    aria-label="{{ $feed->getAriaLabel() }}"
        tabindex="0"
        @scroll.passive="onScroll()"
        @keydown="handleKeydown($event)"
        @focusin="onFocusIn($event)"
    >
        <div
            class="arch-windowed-feed__sticky-group"
            role="heading"
            aria-level="3"
            x-show="stickyGroup !== null"
            x-text="stickyGroup"
            aria-hidden="true"
        ></div>

        <div class="arch-windowed-feed__track">
            <div class="arch-windowed-feed__spacer" aria-hidden="true" :style="spacerStyle"></div>
            <template x-for="entry in windowEntries" :key="`${entry.type}:${entry.key}`">
                <div class="arch-windowed-feed__window-entry">
                    <template x-if="entry.type === 'group'">
                        <div class="arch-windowed-feed__group" role="heading" aria-level="3" x-text="entry.label"></div>
                    </template>
                    <template x-if="entry.type === 'item'">
                        <div
                            class="arch-windowed-feed__item"
                            :class="{ 'is-reorderable': reorderable }"
                            role="listitem"
                            :aria-posinset="entry.itemIndex + 1"
                            :aria-setsize="totalItems"
                            :tabindex="focusedItemIndex === entry.itemIndex ? 0 : -1"
                            :data-feed-item-index="entry.itemIndex"
                            :data-feed-item-key="entry.key"
                            :draggable="reorderable"
                        >
                            <div class="arch-windowed-feed__item-content" x-html="entry.html"></div>
                        </div>
                    </template>
                </div>
            </template>
            <div class="arch-windowed-feed__spacer" aria-hidden="true" :style="trailingSpacerStyle"></div>
        </div>
        <template x-if="pinnedFocusedItem">
            <div
                class="arch-windowed-feed__item arch-windowed-feed__item--focus-pinned"
                role="listitem"
                :aria-posinset="pinnedFocusedItem.itemIndex + 1"
                :aria-setsize="totalItems"
                :tabindex="0"
                :data-feed-item-index="pinnedFocusedItem.itemIndex"
                :data-feed-item-key="pinnedFocusedItem.key"
            >
                <div class="arch-windowed-feed__item-content" x-html="pinnedFocusedItem.html"></div>
            </div>
        </template>
    </div>

    <p class="arch-windowed-feed__status" role="status" aria-live="polite" x-show="loading">
        {{ __('architect::architect.windowed_feed_loading') }}
    </p>
    <p class="arch-windowed-feed__error" role="alert" x-show="error" x-text="error"></p>
    <p class="arch-windowed-feed__empty" x-show="!error && !loading && totalItems === 0">
        {{ $feed->getEmptyMessage() }}
    </p>
</section>
