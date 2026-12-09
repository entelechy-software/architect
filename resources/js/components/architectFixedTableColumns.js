export function createArchitectFixedTableColumns() {
    return {
        _table: null,
        _frame: null,
        _resizeObserver: null,
        _mutationObserver: null,

        mount(table) {
            this._table = table;
            const thead = table.querySelector('thead');
            const schedule = () => this.scheduleUpdate();

            if (typeof ResizeObserver !== 'undefined') {
                this._resizeObserver = new ResizeObserver(schedule);
                this._resizeObserver.observe(table);
                const wrapper = table.closest('.arch-table-wrap');
                if (wrapper) this._resizeObserver.observe(wrapper);
                for (const header of table.querySelectorAll('thead th[data-arch-fixed-column]')) {
                    this._resizeObserver.observe(header);
                }
            }

            if (typeof MutationObserver !== 'undefined' && thead) {
                this._mutationObserver = new MutationObserver(schedule);
                this._mutationObserver.observe(thead, {
                    attributes: true,
                    attributeFilter: ['style'],
                    childList: true,
                    subtree: true,
                });
            }

            this.updateOffsets();
        },

        destroy() {
            if (this._frame !== null && typeof cancelAnimationFrame === 'function') {
                cancelAnimationFrame(this._frame);
            }
            this._resizeObserver?.disconnect();
            this._mutationObserver?.disconnect();
            this._table = null;
        },

        scheduleUpdate() {
            if (this._frame !== null) return;
            const schedule = typeof requestAnimationFrame === 'function'
                ? requestAnimationFrame
                : (callback) => setTimeout(callback, 0);
            this._frame = schedule(() => {
                this._frame = null;
                this.updateOffsets();
            });
        },

        updateOffsets() {
            if (!this._table) return;

            const headers = Array.from(this._table.querySelectorAll('thead th[data-arch-fixed-column]'));
            const visibleHeaders = headers.filter((header) => (
                getComputedStyle(header).display !== 'none'
                && header.getBoundingClientRect().width > 0
            ));
            const direction = getComputedStyle(this._table).direction;
            const cellsByKey = new Map();

            for (const cell of this._table.querySelectorAll('[data-arch-fixed-column]')) {
                const key = cell.dataset.archFixedColumn;
                if (!cellsByKey.has(key)) cellsByKey.set(key, []);
                cellsByKey.get(key).push(cell);
            }

            const applyOffsets = (orderedHeaders) => {
                let offset = 0;
                for (const header of orderedHeaders) {
                    const key = header.dataset.archFixedColumn;
                    const value = `${offset}px`;
                    for (const cell of cellsByKey.get(key) ?? []) {
                        if (cell.style.getPropertyValue('--arch-fixed-offset') !== value) {
                            cell.style.setProperty('--arch-fixed-offset', value);
                        }
                    }
                    offset += header.getBoundingClientRect().width;
                }
            };

            const startHeaders = visibleHeaders.filter((header) => (
                header.classList.contains('arch-table-column--fixed-start')
            ));
            const endHeaders = visibleHeaders.filter((header) => (
                header.classList.contains('arch-table-column--fixed-end')
            ));

            if (direction === 'rtl') startHeaders.reverse();
            else endHeaders.reverse();

            applyOffsets(startHeaders);
            applyOffsets(endHeaders);
        },
    };
}

export function registerArchitectFixedTableColumns(Alpine) {
    Alpine.data('architectFixedTableColumns', createArchitectFixedTableColumns);
}
