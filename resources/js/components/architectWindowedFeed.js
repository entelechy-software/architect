export function createArchitectWindowedFeed(options = {}) {
    const config = {
        direction: options.direction === 'horizontal' ? 'horizontal' : 'vertical',
        itemHeight: Math.max(24, Number(options.itemHeight) || 48),
        overscan: Math.max(0, Math.min(8, options.overscan === undefined ? 8 : Number(options.overscan) || 0)),
        maxVisibleItems: Math.max(1, Math.min(40, Number(options.maxVisibleItems) || 40)),
        loadMoreThreshold: Math.max(0, options.loadMoreThreshold === undefined ? 8 : Number(options.loadMoreThreshold) || 0),
        reorderable: Boolean(options.reorderable),
    };

    return {
        ...config,
        id: '',
        ariaLabel: 'Items',
        items: [],
        entries: [],
        windowEntries: [],
        error: '',
        loading: false,
        hasMore: false,
        reorderKeys: [],
        focusedItemIndex: -1,
        stickyGroup: null,
        leadingSpacer: 0,
        trailingSpacer: 0,
        firstEntryIndex: 0,
        _root: null,
        _viewport: null,
        _observer: null,
        _frame: null,
        _onScroll: null,
        _lastLoadMoreOffset: -1,
        _draggedKey: null,
        _entryIndexByItem: new Map(),

        mount(root) {
            this._root = root;
            this._viewport = root.querySelector('.arch-windowed-feed__viewport') || root;
            this.id = root.id;
            this.ariaLabel = this._viewport.getAttribute('aria-label') || 'Items';
            this.syncAttributes();
            this._onScroll = this.onScroll.bind(this);

            if (typeof MutationObserver !== 'undefined') {
                this._observer = new MutationObserver((mutations) => {
                    if (mutations.some((mutation) => mutation.attributeName === 'data-items')) {
                        this._lastLoadMoreOffset = -1;
                        this.syncAttributes();
                        this.updateWindow();
                    } else {
                        this.syncStateAttributes();
                        this.updateWindow();
                    }
                });
                this._observer.observe(root, {
                    attributes: true,
                    attributeFilter: ['data-items', 'data-has-more', 'data-loading', 'data-error'],
                });
            }

            this._viewport.addEventListener('scroll', this._onScroll, { passive: true });
            this.updateWindow();
        },

        destroy() {
            if (this._frame !== null && typeof cancelAnimationFrame === 'function') {
                cancelAnimationFrame(this._frame);
            }
            this._observer?.disconnect();
            if (this._onScroll) this._viewport?.removeEventListener('scroll', this._onScroll);
        },

        syncAttributes() {
            try {
                const entries = JSON.parse(this._root?.dataset.items || '[]');
                if (!Array.isArray(entries)) {
                    throw new TypeError('WindowedFeed data must be an array.');
                }
                this.replaceEntries(entries);
            } catch (error) {
                this.error = error instanceof Error ? error.message : 'WindowedFeed data could not be loaded.';
                this.items = [];
                this.entries = [];
                this.updateWindow();
            }
            this.syncStateAttributes();
        },

        syncStateAttributes() {
            if (!this._root) return;
            this.hasMore = this._root.dataset.hasMore === 'true';
            this.loading = this._root.dataset.loading === 'true';
            this.error = this._root.dataset.error || '';
        },

        replaceEntries(entries) {
            const previousFocusedKey = this.items[this.focusedItemIndex]?.key;
            const itemEntries = entries.filter((entry) => entry?.type === 'item');
            const keys = new Set();

            for (const entry of itemEntries) {
                if (typeof entry.key !== 'string' || entry.key.length === 0 || keys.has(entry.key)) {
                    throw new TypeError('WindowedFeed item keys must be non-empty and unique strings.');
                }
                keys.add(entry.key);
                if (typeof entry.html !== 'string') {
                    throw new TypeError(`WindowedFeed item "${entry.key}" has no rendered content.`);
                }
            }

            this.items = itemEntries;
            this.entries = entries;
            this._entryIndexByItem = new Map();
            this.items.forEach((entry, index) => {
                entry.itemIndex = index;
            });
            this.entries.forEach((entry, index) => {
                if (entry.type === 'item') {
                    this._entryIndexByItem.set(entry.itemIndex, index);
                }
            });

            this.reorderKeys = this.items.map((entry) => entry.key);
            const focusIndex = this.items.findIndex((entry) => entry.key === previousFocusedKey);
            this.focusedItemIndex = focusIndex;
        },

        get scrollOffset() {
            if (!this._viewport) return 0;
            if (this.direction === 'vertical') return this._viewport.scrollTop;

            const maximum = Math.max(0, this._viewport.scrollWidth - this._viewport.clientWidth);
            const raw = this._viewport.scrollLeft;
            if (raw < 0) return -raw;
            return getComputedStyle(this._viewport).direction === 'rtl' ? maximum - raw : raw;
        },

        set scrollOffset(offset) {
            if (!this._viewport) return;
            if (this.direction === 'vertical') {
                this._viewport.scrollTop = offset;
                return;
            }

            const maximum = Math.max(0, this._viewport.scrollWidth - this._viewport.clientWidth);
            this._viewport.scrollLeft = getComputedStyle(this._viewport).direction === 'rtl' ? maximum - offset : offset;
        },

        get viewportSize() {
            if (!this._viewport) return this.itemHeight;
            return this.direction === 'vertical' ? this._viewport.clientHeight : this._viewport.clientWidth;
        },

        get totalItems() {
            return this.items.length;
        },

        get totalEntries() {
            return this.entries.length;
        },

        get spacerStyle() {
            const axis = this.direction === 'vertical' ? 'height' : 'width';
            return `${axis}:${this.itemHeight * this.leadingSpacer}px;flex:none`;
        },

        get trailingSpacerStyle() {
            const axis = this.direction === 'vertical' ? 'height' : 'width';
            return `${axis}:${this.itemHeight * this.trailingSpacer}px;flex:none`;
        },

        get pinnedFocusedItem() {
            const entryIndex = this._entryIndexByItem.get(this.focusedItemIndex);
            if (entryIndex === undefined) return null;
            if (entryIndex >= this.firstEntryIndex && entryIndex < this.firstEntryIndex + this.windowEntries.length) return null;
            return this.items[this.focusedItemIndex] ?? null;
        },

        updateWindow() {
            if (!this._root || this.entries.length === 0) {
                this.windowEntries = [];
                this.leadingSpacer = 0;
                this.trailingSpacer = 0;
                this.firstEntryIndex = 0;
                this.stickyGroup = null;
                return;
            }

            const maximumOffset = Math.max(0, this.entries.length * this.itemHeight - this.viewportSize);
            if (this.scrollOffset > maximumOffset) this.scrollOffset = maximumOffset;

            const visibleCount = Math.max(1, Math.min(
                this.maxVisibleItems,
                Math.ceil(this.viewportSize / this.itemHeight),
            ));
            const visibleStart = Math.floor(this.scrollOffset / this.itemHeight);
            const first = Math.max(0, visibleStart - this.overscan);
            const end = Math.min(this.entries.length, visibleStart + visibleCount + this.overscan);

            this.firstEntryIndex = first;
            this.windowEntries = this.entries.slice(first, end);
            this.leadingSpacer = first;
            this.trailingSpacer = this.entries.length - end;
            this.stickyGroup = null;

            if (first > 0) {
                for (let index = first - 1; index >= 0; index--) {
                    if (this.entries[index].type === 'group') {
                        this.stickyGroup = this.entries[index].label;
                        break;
                    }
                }
            }

            this.requestMoreIfNeeded(end);
        },

        onScroll() {
            if (this._frame !== null) return;
            const schedule = typeof requestAnimationFrame === 'function'
                ? requestAnimationFrame
                : (callback) => setTimeout(callback, 0);
            this._frame = schedule(() => {
                this._frame = null;
                this.updateWindow();
            });
        },

        requestMoreIfNeeded(end) {
            if (
                !this.hasMore
                || this.loading
                || this.totalItems === 0
                || this.entries.length - end > this.loadMoreThreshold
                || this._lastLoadMoreOffset === this.totalItems
            ) {
                return;
            }

            this._lastLoadMoreOffset = this.totalItems;
            this._root?.dispatchEvent(new CustomEvent('architect:windowed-feed:load-more', {
                bubbles: true,
                detail: {
                    feedId: this.id,
                    offset: this.totalItems,
                    cursor: this.items.at(-1)?.key ?? null,
                },
            }));
        },

        onFocusIn(event) {
            const item = event.target?.closest?.('[data-feed-item-index]');
            if (item) {
                this.focusedItemIndex = Number(item.dataset.feedItemIndex);
                this.updateWindow();
            }
        },

        handleKeydown(event) {
            const horizontal = this.direction === 'horizontal';
            let delta = 0;

            if (event.altKey && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                this.focusAdjacentGroup(event.key === 'ArrowDown' ? 1 : -1);
                event.preventDefault();
                return;
            } else if (horizontal && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
                const rtl = this._viewport && getComputedStyle(this._viewport).direction === 'rtl';
                delta = event.key === 'ArrowRight' ? (rtl ? -1 : 1) : (rtl ? 1 : -1);
            } else if (!horizontal && event.key === 'ArrowDown') {
                delta = 1;
            } else if (!horizontal && event.key === 'ArrowUp') {
                delta = -1;
            } else if (event.key === 'Home') {
                this.focusItem(0);
                event.preventDefault();
                return;
            } else if (event.key === 'End') {
                this.focusItem(this.totalItems - 1);
                event.preventDefault();
                return;
            } else if (event.key === 'PageDown' || event.key === 'PageUp') {
                const pages = Math.max(1, Math.floor(this.viewportSize / this.itemHeight));
                delta = (event.key === 'PageDown' ? 1 : -1) * pages;
            } else {
                return;
            }

            this.focusItem(Math.max(0, Math.min(this.totalItems - 1, this.focusedItemIndex < 0
                ? (delta < 0 ? this.totalItems - 1 : 0)
                : this.focusedItemIndex + delta)));
            event.preventDefault();
        },

        focusAdjacentGroup(direction) {
            const groupStarts = this.entries
                .filter((entry) => entry.type === 'group' && Number.isInteger(entry.itemIndex))
                .map((entry) => entry.itemIndex);
            if (groupStarts.length === 0) return;

            const target = direction > 0
                ? groupStarts.find((index) => index > this.focusedItemIndex)
                : groupStarts.filter((index) => index < this.focusedItemIndex).at(-1);
            if (target !== undefined) this.focusItem(target);
        },

        focusItem(index) {
            if (index < 0 || index >= this.totalItems) return;
            this.focusedItemIndex = index;

            const entryIndex = this._entryIndexByItem.get(index);
            if (entryIndex === undefined) return;
            const start = this.scrollOffset;
            const end = start + this.viewportSize;
            const itemStart = entryIndex * this.itemHeight;
            const itemEnd = itemStart + this.itemHeight;
            if (itemStart < start) this.scrollOffset = itemStart;
            else if (itemEnd > end) this.scrollOffset = itemEnd - this.viewportSize;

            this.updateWindow();
            const focus = () => {
                const item = this._root?.querySelector(`[data-feed-item-index="${index}"]`);
                item?.focus();
            };
            if (typeof requestAnimationFrame === 'function') requestAnimationFrame(focus);
            else setTimeout(focus, 0);
        },

        onDragStart(event) {
            if (!this.reorderable) return;
            const key = event.target?.closest?.('[data-feed-item-key]')?.dataset.feedItemKey;
            if (!key) return;
            this._draggedKey = key;
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', key);
            }
        },

        onDragOver(event) {
            if (this.reorderable) event.preventDefault();
        },

        onDrop(event) {
            if (!this.reorderable || !this._draggedKey) return;
            const targetKey = event.target?.closest?.('[data-feed-item-key]')?.dataset.feedItemKey;
            if (!targetKey || targetKey === this._draggedKey) return;
            event.preventDefault();

            const from = this.reorderKeys.indexOf(this._draggedKey);
            const to = this.reorderKeys.indexOf(targetKey);
            if (from < 0 || to < 0) return;
            const [moved] = this.reorderKeys.splice(from, 1);
            this.reorderKeys.splice(to, 0, moved);
            const byKey = new Map(this.items.map((entry) => [entry.key, entry]));
            this.replaceEntries(this.reorderKeys.map((key, index) => ({
                ...byKey.get(key),
                itemIndex: index,
            })));
            this.updateWindow();
            this._root?.dispatchEvent(new CustomEvent('architect:windowed-feed:reorder', {
                bubbles: true,
                detail: {
                    feedId: this.id,
                    keys: [...this.reorderKeys],
                },
            }));
            this._draggedKey = null;
        },
    };
}

export function registerArchitectWindowedFeed(Alpine) {
    Alpine.data('architectWindowedFeed', createArchitectWindowedFeed);
}
