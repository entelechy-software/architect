import Sortable from 'sortablejs';
import { observeSortableMotion } from './sortableMotion.js';

/**
 * Where a keyboard press moves an item: the new index for Alt+Up / Alt+Down / Alt+Home / Alt+End, or null when the key
 * does nothing here (another key, or the item is already at that end).
 *
 * @param {string} key
 * @param {number} index
 * @param {number} count
 * @returns {number|null}
 */
export function architectSortableKeyTarget(key, index, count) {
    switch (key) {
        case 'ArrowUp':
            return index > 0 ? index - 1 : null;
        case 'ArrowDown':
            return index < count - 1 ? index + 1 : null;
        case 'Home':
            return index > 0 ? 0 : null;
        case 'End':
            return index < count - 1 ? count - 1 : null;
        default:
            return null;
    }
}

/** The ids of a list's items, in the order they are on screen. */
export function architectSortableIds(list, selector = '[data-sortable-id]') {
    return Array.from(list.querySelectorAll(`:scope > ${selector}`)).map((el) => el.dataset.sortableId);
}

/** Puts a list's items back in the given order. Safe to run when they already are. */
export function architectSortableRestore(list, ids, selector = '[data-sortable-id]') {
    const byId = new Map(Array.from(list.querySelectorAll(`:scope > ${selector}`)).map((el) => [el.dataset.sortableId, el]));
    const anchor = list.querySelector(':scope > :not([data-sortable-id])');

    ids.forEach((id) => {
        const el = byId.get(id);
        if (el) list.insertBefore(el, anchor);
    });
}

const fill = (template, values) => template.replace(/:(\w+)/g, (match, name) => (name in values ? String(values[name]) : match));

/**
 * A drag-to-reorder list. Sits on any element with an `x-ref="list"` container whose children carry `data-sortable-id`.
 * `onReorder(ids)` receives the new order and may return a promise; resolving to false (or rejecting) puts the list back.
 *
 * Keyboard: with focus on a row's handle, Alt+Up/Down moves it one place, Alt+Home/End to the ends. The change is sent
 * once the key presses stop, and announced through the `x-ref="status"` live region.
 *
 * @param {Object}   options
 * @param {?string}  options.handle     Selector of the drag handle inside a row; null makes the whole row draggable.
 * @param {boolean}  options.disabled   Read-only: no drag, no keys.
 * @param {Function} options.onReorder
 * @param {Function} options.onFailed   Called after the list has been put back; the component uses it to fetch the real order.
 * @param {Object}   options.messages   `moved` and `failed` templates for the live region.
 * @param {number}   options.keyDelay   Milliseconds of quiet before keyboard moves are sent.
 */
export function architectSortable({ handle = null, disabled = false, onReorder = async () => true, onFailed = () => {}, messages = {}, keyDelay = 450 } = {}) {
    return {
        sortable: null,
        before: null,
        timer: null,
        destroyed: false,
        stopMotion: null,

        init() {
            const list = this.$refs.list;
            if (disabled) return;

            this.sortable = Sortable.create(list, {
                draggable: '[data-sortable-id]',
                handle: handle ?? undefined,
                animation: 150,
                delay: 150,
                delayOnTouchOnly: true,
                ghostClass: 'arch-sortable__item--ghost',
                chosenClass: 'arch-sortable__item--chosen',
                dragClass: 'arch-sortable__item--drag',
                onStart: () => { this.before = architectSortableIds(list); },
                onEnd: () => this.commit(),
            });
            this.stopMotion = observeSortableMotion([this.sortable]);

            list.addEventListener('keydown', (event) => this.onKey(event));
        },

        destroy() {
            this.destroyed = true;
            clearTimeout(this.timer);
            this.stopMotion?.();
            this.sortable?.destroy();
        },

        onKey(event) {
            if (!event.altKey || event.ctrlKey || event.metaKey) return;

            const item = event.target.closest?.('[data-sortable-id]');
            if (!item || !event.target.closest('[data-sortable-handle]')) return;

            const list = this.$refs.list;
            const items = Array.from(list.querySelectorAll(':scope > [data-sortable-id]'));
            const index = items.indexOf(item);
            const target = architectSortableKeyTarget(event.key, index, items.length);
            if (target === null) return;

            event.preventDefault();
            if (this.before === null) this.before = architectSortableIds(list);

            const others = items.filter((el) => el !== item);
            list.insertBefore(item, others[target] ?? null);
            (item.matches('[data-sortable-handle]') ? item : item.querySelector('[data-sortable-handle]'))?.focus();
            this.announce('moved', { item: item.dataset.sortableLabel ?? '', position: target + 1, total: items.length });

            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.commit(), keyDelay);
        },

        async commit() {
            const list = this.$refs.list;
            const before = this.before;
            this.before = null;
            if (!before || this.destroyed) return;

            const ids = architectSortableIds(list);
            if (ids.join('\u0000') === before.join('\u0000')) return;

            let ok = true;
            try {
                ok = (await onReorder(ids)) !== false;
            } catch {
                ok = false;
            }

            if (!ok && !this.destroyed) {
                architectSortableRestore(list, before);
                this.announce('failed', { item: '' });
                onFailed();
            }
        },

        announce(name, values) {
            const text = messages[name];
            if (text && this.$refs.status) this.$refs.status.textContent = fill(text, values);
        },
    };
}

export function registerArchitectSortable(Alpine) {
    Alpine.data('architectSortable', architectSortable);
}
