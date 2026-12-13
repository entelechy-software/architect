const pad = (n) => String(n).padStart(2, '0');

/** A `YYYY-MM-DD` string as a UTC-midnight Date, so day arithmetic never meets a daylight saving change. */
export function architectCalendarParse(iso) {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d));
}

export function architectCalendarFormat(date) {
    return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
}

const addMonths = (date, months) => {
    const target = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + months, 1));
    const last = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();
    target.setUTCDate(Math.min(date.getUTCDate(), last));

    return target;
};

/**
 * Where a key press moves the focused day in the month grid, as a `YYYY-MM-DD` string, or null if it is not a movement key.
 * Arrows move a day or a week, Home and End go to the start and end of the week, Page Up and Down a month (a year with Shift).
 * `weekStartsOn` is 0 for Sunday ... 6 for Saturday.
 */
export function architectCalendarKeyTarget(key, iso, weekStartsOn = 1, shift = false) {
    const date = architectCalendarParse(iso);
    const day = (offset) => new Date(date.getTime() + offset * 86400000);
    const startOfWeek = (date.getUTCDay() - weekStartsOn + 7) % 7;

    switch (key) {
        case 'ArrowLeft': return architectCalendarFormat(day(-1));
        case 'ArrowRight': return architectCalendarFormat(day(1));
        case 'ArrowUp': return architectCalendarFormat(day(-7));
        case 'ArrowDown': return architectCalendarFormat(day(7));
        case 'Home': return architectCalendarFormat(day(-startOfWeek));
        case 'End': return architectCalendarFormat(day(6 - startOfWeek));
        case 'PageUp': return architectCalendarFormat(addMonths(date, shift ? -12 : -1));
        case 'PageDown': return architectCalendarFormat(addMonths(date, shift ? 12 : 1));
        default: return null;
    }
}

/**
 * The date and time of a click in a week/day column: the half hour under the pointer, as `YYYY-MM-DDTHH:MM`.
 *
 * @param {string} date          The column's day.
 * @param {number} offsetY       Pointer position from the top of the column.
 * @param {number} height        Height of the column.
 * @param {number} gridStart     Minutes from midnight at the top of the column.
 * @param {number} gridMinutes   Minutes the column covers.
 */
export function architectCalendarSlot(date, offsetY, height, gridStart, gridMinutes) {
    const ratio = Math.min(Math.max(offsetY / height, 0), 0.999999);
    const minutes = gridStart + Math.floor((ratio * gridMinutes) / 30) * 30;

    return `${date}T${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
}

/**
 * Keyboard and slot-click behaviour for the calendar views. The month grid is a roving-tabindex grid: arrows move between
 * days (asking the server for another month when the target is not on screen), Enter and Space choose the day.
 *
 * @param {Object}   options
 * @param {number}   options.weekStartsOn
 * @param {Function} options.onGoTo  Called with a `YYYY-MM-DD` date that is not in the grid.
 * @param {boolean}  options.doubleClickDates  Whether the server handles a double click on a day or slot.
 * @param {?string}  options.rememberLayers  Local storage key under which the hidden layers are kept in this browser.
 */
export function architectCalendar({ weekStartsOn = 1, onGoTo = () => {}, rememberLayers = null, doubleClickDates = false } = {}) {
    return {
        pendingFocus: null,
        observer: null,

        init() {
            this.root = this.$el;
            this.root.addEventListener('keydown', (event) => this.onKey(event));
            this.root.addEventListener('click', (event) => this.onGridClick(event, 'selectDate'));
            if (doubleClickDates) this.root.addEventListener('dblclick', (event) => this.onGridClick(event, 'selectDateDouble'));
            this.restoreLayers();

            // A Livewire update replaces the cells; focus the one we were heading for once it exists.
            this.observer = new MutationObserver(() => this.applyPendingFocus());
            this.observer.observe(this.root, { childList: true, subtree: true });
        },

        /** Restores the layers this browser hid last time, then keeps the stored list up to date. */
        restoreLayers() {
            if (!rememberLayers) return;

            try {
                const stored = JSON.parse(window.localStorage.getItem(rememberLayers) ?? 'null');
                if (Array.isArray(stored)) this.$wire.setHiddenLayers(stored.filter((key) => typeof key === 'string'));
            } catch {
                // Unreadable or unavailable storage: keep the defaults.
            }

            this.$wire.$watch('hiddenLayers', (hidden) => {
                try {
                    window.localStorage.setItem(rememberLayers, JSON.stringify(hidden ?? []));
                } catch {
                    // Storage full or blocked: the choice simply is not remembered.
                }
            });
        },

        destroy() {
            this.observer?.disconnect();
        },

        cell(date) {
            return this.root.querySelector(`.arch-calendar__day[data-date="${date}"]`);
        },

        focusCell(cell) {
            this.root.querySelectorAll('.arch-calendar__day[tabindex="0"]').forEach((other) => other.setAttribute('tabindex', '-1'));
            cell.setAttribute('tabindex', '0');
            cell.focus();
        },

        applyPendingFocus() {
            if (!this.pendingFocus) return;

            const cell = this.cell(this.pendingFocus);
            if (!cell) return;

            this.pendingFocus = null;
            this.focusCell(cell);
        },

        onKey(event) {
            const cell = event.target;
            if (!cell.classList?.contains('arch-calendar__day') || event.altKey || event.ctrlKey || event.metaKey) return;

            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                cell.click();
                return;
            }

            const target = architectCalendarKeyTarget(event.key, cell.dataset.date, weekStartsOn, event.shiftKey);
            if (target === null) return;

            event.preventDefault();
            const next = this.cell(target);

            if (next) {
                this.focusCell(next);
            } else {
                this.pendingFocus = target;
                onGoTo(target);
            }
        },

        /** A (double) click on an empty part of a week/day column chooses the half hour under the pointer. */
        onGridClick(event, method) {
            const column = event.target.closest?.('.arch-calendar__col');
            if (!column || event.target.closest('.arch-calendar__event')) return;

            const rect = column.getBoundingClientRect();
            const slot = architectCalendarSlot(
                column.dataset.date,
                event.clientY - rect.top,
                rect.height,
                Number(column.dataset.gridStart),
                Number(column.dataset.gridMinutes),
            );

            this.$wire[method](slot);
        },
    };
}

export function registerArchitectCalendar(Alpine) {
    Alpine.data('architectCalendar', architectCalendar);
}
