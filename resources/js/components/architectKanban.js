import Sortable from 'sortablejs';
import { architectKanbanMove } from './architectKanbanMove.js';
import { observeSortableMotion } from './sortableMotion.js';

const CARD = '[data-kanban-id]';
const CARDS = '[data-kanban-cards]';

const fill = (template, values) => template.replace(/:(\w+)/g, (match, name) => (name in values ? String(values[name]) : match));
const cardsIn = (container) => Array.from(container.querySelectorAll(`:scope > ${CARD}`));

/** Which card ids sit in which column, as `{ columnValue: [ids] }`. */
export function architectKanbanSnapshot(board) {
    const snapshot = {};
    board.querySelectorAll(CARDS).forEach((container) => {
        snapshot[container.dataset.kanbanCards] = cardsIn(container).map((el) => el.dataset.kanbanId);
    });

    return snapshot;
}

/** Puts every card back where a snapshot had it. Safe to run when they already are. */
export function architectKanbanRestore(board, snapshot) {
    const cards = new Map(Array.from(board.querySelectorAll(CARD)).map((el) => [el.dataset.kanbanId, el]));

    board.querySelectorAll(CARDS).forEach((container) => {
        (snapshot[container.dataset.kanbanCards] ?? []).forEach((id) => {
            const el = cards.get(id);
            if (el) container.appendChild(el);
        });
    });
}

/**
 * A board of cards in columns. Columns are `[data-kanban-cards="value"]` containers holding `[data-kanban-id]` cards.
 * `onMove(id, column, index)` is called when a card lands somewhere new and may return a promise; resolving to false (or
 * rejecting) puts every card back and calls `onFailed`.
 *
 * With `reorder` off, nothing stores the order inside a column, so a card dropped elsewhere in its own column is put back
 * (they can only change column). Sorting stays enabled in the lists so a card can be dropped anywhere in another column.
 * Keyboard: Alt+Left/Right moves a focused card to the neighbouring column, Alt+Up/Down within its column (when
 * `reorder` is on). A run of key presses is sent once, when it stops, and each move is announced in `x-ref="status"`.
 */
export function architectKanban({ group, disabled = false, reorder = false, directionAwareKeyboard = false, onMove = async () => true, onFailed = () => {}, messages = {}, keyDelay = 450 } = {}) {
    return {
        sortables: [],
        before: null,
        timer: null,
        pending: null,
        destroyed: false,
        stopMotion: null,

        init() {
            // $el is the element running the current handler, so keep the board root.
            this.board = this.$el;
            if (disabled) return;

            this.board.querySelectorAll(CARDS).forEach((container) => {
                this.sortables.push(Sortable.create(container, {
                    group,
                    draggable: CARD,
                    animation: 150,
                    delay: 150,
                    delayOnTouchOnly: true,
                    ghostClass: 'arch-kanban__card--ghost',
                    chosenClass: 'arch-kanban__card--chosen',
                    dragClass: 'arch-kanban__card--drag',
                    onStart: () => { this.before = architectKanbanSnapshot(this.board); },
                    onEnd: (event) => this.commit(event.item),
                }));
            });

            this.stopMotion = observeSortableMotion(this.sortables);
            this.board.addEventListener('keydown', (event) => this.onKey(event));
        },

        destroy() {
            this.destroyed = true;
            clearTimeout(this.timer);
            this.stopMotion?.();
            this.sortables.forEach((sortable) => sortable.destroy());
        },

        onKey(event) {
            if (!event.altKey || event.ctrlKey || event.metaKey || !event.key.startsWith('Arrow')) return;

            const card = event.target.closest?.(CARD);
            if (!card || event.target !== card) return;
            if (!reorder && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) return;

            const containers = Array.from(this.board.querySelectorAll(CARDS));
            const from = containers.indexOf(card.parentElement);
            const row = cardsIn(card.parentElement).indexOf(card);
            const sizes = containers.map((c) => cardsIn(c).length - (c === card.parentElement ? 1 : 0));
            const rtl = directionAwareKeyboard && getComputedStyle(this.board).direction === 'rtl';
            const move = architectKanbanMove(event.key, from, row, sizes, rtl);
            if (move === null) return;

            event.preventDefault();
            if (this.before === null) this.before = architectKanbanSnapshot(this.board);

            const target = containers[move.column];
            const siblings = cardsIn(target).filter((el) => el !== card);
            target.insertBefore(card, siblings[move.row] ?? null);
            card.focus();
            this.announce('moved', {
                item: card.dataset.kanbanLabel ?? '',
                column: target.closest('[data-kanban-column]')?.dataset.title ?? '',
                position: move.row + 1,
                total: cardsIn(target).length,
            });

            this.pending = card;
            this.updateCounts();
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.commit(card), keyDelay);
        },

        async commit(card) {
            const before = this.before;
            this.before = null;
            this.pending = null;
            this.updateCounts();
            if (!before || this.destroyed || !card.parentElement) return;

            const column = card.parentElement.dataset.kanbanCards;
            const index = cardsIn(card.parentElement).indexOf(card);
            const id = card.dataset.kanbanId;

            const was = Object.entries(before).find(([, ids]) => ids.includes(id));
            if (was && was[0] === column && was[1].indexOf(id) === index) return;
            if (!reorder && was && was[0] === column) {
                architectKanbanRestore(this.board, before);
                this.updateCounts();
                return;
            }

            let ok = true;
            try {
                ok = (await onMove(id, column, index)) !== false;
            } catch {
                ok = false;
            }

            if (!ok && !this.destroyed) {
                architectKanbanRestore(this.board, before);
                this.updateCounts();
                this.announce('failed', { item: card.dataset.kanbanLabel ?? '' });
                onFailed();
            }
        },

        updateCounts() {
            this.board.querySelectorAll('[data-kanban-column]').forEach((column) => {
                const count = column.querySelector('[data-kanban-count]');
                const cards = column.querySelector(CARDS);
                if (count && cards) count.textContent = String(cardsIn(cards).length);
            });
        },

        announce(name, values) {
            const text = messages[name];
            if (text && this.$refs.status) this.$refs.status.textContent = fill(text, values);
        },
    };
}

export function registerArchitectKanban(Alpine) {
    Alpine.data('architectKanban', architectKanban);
}
