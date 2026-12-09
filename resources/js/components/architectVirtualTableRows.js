export function createArchitectVirtualTableRows(options = {}) {
    return {
        rowHeight: Math.max(24, Number(options.rowHeight) || 48),
        overscan: Math.max(0, Math.min(8, options.overscan === undefined ? 8 : Number(options.overscan) || 0)),
        maxVisibleRows: Math.max(1, Math.min(40, Number(options.maxVisibleRows) || 40)),
        _tbody: null,
        _scroll: null,
        _rows: [],
        _rowSet: new Set(),
        _topSpacer: null,
        _bottomSpacer: null,
        _observer: null,
        _frame: null,
        _rowsDirty: false,
        _onScroll: null,
        _onFocusOut: null,
        _colspan: 1,
        _lastFirst: -1,
        _lastEnd: -1,

        mount(tbody, colspan = 1) {
            this._tbody = tbody;
            this._scroll = tbody.closest('.arch-table-wrap');
            this._colspan = Math.max(1, Number(colspan) || 1);
            this._onScroll = this.onScroll.bind(this);
            this._onFocusOut = () => this.scheduleWindowUpdate();
            this._scroll?.addEventListener('scroll', this._onScroll, { passive: true });
            tbody.addEventListener('focusout', this._onFocusOut);
            this._rowsDirty = true;

            if (typeof MutationObserver !== 'undefined') {
                this._observer = new MutationObserver(() => {
                    this._rowsDirty = true;
                    this.scheduleSync();
                });
                this._observer.observe(tbody, { childList: true });
            }

            this.scheduleSync();
        },

        destroy() {
            if (this._frame !== null && typeof cancelAnimationFrame === 'function') {
                cancelAnimationFrame(this._frame);
            }
            this._observer?.disconnect();
            if (this._onScroll) this._scroll?.removeEventListener('scroll', this._onScroll);
            if (this._onFocusOut) this._tbody?.removeEventListener('focusout', this._onFocusOut);
        },

        get viewportHeight() {
            return this._scroll?.clientHeight || this.rowHeight * this.maxVisibleRows;
        },

        syncRows() {
            if (!this._tbody) return;

            const currentRows = Array.from(this._tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]'));
            const currentKeys = currentRows.map((row) => row.dataset.archWindowedKey);
            const hasNewNodes = currentRows.some((row) => !this._rowSet.has(row));
            const changedLength = currentRows.length !== this._rows.length;
            const orderChanged = currentRows.length === this._rows.length
                && currentRows.some((row, index) => row !== this._rows[index]);

            if (hasNewNodes || changedLength || orderChanged) {
                this.replaceRows(currentRows, currentKeys);
            } else {
                this.updateWindow();
            }
        },

        replaceRows(rows, currentKeys) {
            const active = typeof document === 'undefined' ? null : document.activeElement;
            const focusedRow = active?.closest?.('tr[data-arch-windowed-row]');
            const focusedKey = focusedRow?.dataset.archWindowedKey;
            const focusedSelector = this.focusSelector(active);

            this._rows = rows;
            this._rowSet = new Set(rows);
            this._lastFirst = -1;
            this._lastEnd = -1;

            if (rows.length === 0) {
                this._topSpacer?.remove();
                this._bottomSpacer?.remove();
                this._topSpacer = null;
                this._bottomSpacer = null;
                return;
            }

            this.ensureSpacers();
            this.updateWindow(true);

            if (focusedKey !== undefined && focusedKey !== null) {
                const replacement = this._rows.find((row) => row.dataset.archWindowedKey === focusedKey);
                const target = replacement && this.findFocusTarget(replacement, focusedSelector);
                if (target && target !== active) target.focus({ preventScroll: true });
                else if (!currentKeys.includes(focusedKey)) this._scroll?.focus?.({ preventScroll: true });
            }
        },

        focusSelector(element) {
            if (!element || (typeof document !== 'undefined' && element === document.body)) return null;
            if (element.id && typeof CSS !== 'undefined' && typeof CSS.escape === 'function') return `#${CSS.escape(element.id)}`;
            const label = element.getAttribute?.('aria-label');
            if (label !== null && label !== undefined) return `[aria-label=${JSON.stringify(label)}]`;
            const name = element.getAttribute?.('name');
            if (name) return `[name=${JSON.stringify(name)}]`;
            return element.matches?.('input,button,a,select,textarea,[tabindex]') ? element.tagName.toLowerCase() : null;
        },

        findFocusTarget(row, selector) {
            if (!selector) return null;
            try {
                return row.matches(selector) ? row : row.querySelector(selector);
            } catch {
                return null;
            }
        },

        ensureSpacers() {
            if (!this._topSpacer) this._topSpacer = this.createSpacer();
            if (!this._bottomSpacer) this._bottomSpacer = this.createSpacer();
            if (this._topSpacer.parentNode !== this._tbody) this._tbody.insertBefore(this._topSpacer, this._tbody.firstChild);
            if (this._bottomSpacer.parentNode !== this._tbody) this._tbody.append(this._bottomSpacer);
        },

        createSpacer() {
            const row = document.createElement('tr');
            row.className = 'arch-virtual-table-spacer';
            row.setAttribute('aria-hidden', 'true');
            row.dataset.archVirtualTableSpacer = '';
            const cell = document.createElement('td');
            cell.colSpan = this._colspan;
            row.append(cell);
            return row;
        },

        updateSpacer(row, count) {
            const cell = row?.firstElementChild;
            if (!cell) return;
            cell.colSpan = this._colspan;
            cell.style.height = `${Math.max(0, count) * this.rowHeight}px`;
        },

        updateWindow(force = false) {
            if (this._rows.length === 0) return;
            this.ensureSpacers();

            const maximumOffset = Math.max(0, this._rows.length * this.rowHeight - this.viewportHeight);
            if (this._scroll && this._scroll.scrollTop > maximumOffset) {
                this._scroll.scrollTop = maximumOffset;
            }
            const visibleCount = Math.max(1, Math.min(
                this.maxVisibleRows,
                Math.ceil(this.viewportHeight / this.rowHeight),
            ));
            const visibleStart = Math.floor((this._scroll?.scrollTop ?? 0) / this.rowHeight);
            const first = Math.max(0, visibleStart - this.overscan);
            const end = Math.min(this._rows.length, visibleStart + visibleCount + this.overscan);

            const hasPinnedRow = this._rows.some((row) => row.classList.contains('arch-virtual-table-row--focus-pinned'));
            if (!force && first === this._lastFirst && end === this._lastEnd && !hasPinnedRow) return;
            this._lastFirst = first;
            this._lastEnd = end;
            this.updateSpacer(this._topSpacer, first);
            this.updateSpacer(this._bottomSpacer, this._rows.length - end);

            const windowRows = this._rows.slice(first, end);
            const active = typeof document === 'undefined' ? null : document.activeElement;
            const activeRow = active?.closest?.('tr[data-arch-windowed-row]');
            const pinnedRow = activeRow && this._rowSet.has(activeRow) && !windowRows.includes(activeRow)
                ? activeRow
                : null;

            for (const row of this._rows) {
                if (row === pinnedRow) {
                    row.classList.add('arch-virtual-table-row--focus-pinned');
                } else if (!windowRows.includes(row)) {
                    row.classList.remove('arch-virtual-table-row--focus-pinned');
                    row.remove();
                } else {
                    row.classList.remove('arch-virtual-table-row--focus-pinned');
                }
            }

            let reference = this._bottomSpacer;
            for (let index = windowRows.length - 1; index >= 0; index--) {
                const row = windowRows[index];
                row.dataset.archWindowedIndex = String(first + index);
                if (row.nextElementSibling !== reference) this._tbody.insertBefore(row, reference);
                reference = row;
            }

            if (pinnedRow) {
                if (this._bottomSpacer.nextElementSibling !== pinnedRow) this._tbody.append(pinnedRow);
            } else if (this._bottomSpacer.nextElementSibling !== null) {
                this._tbody.append(this._bottomSpacer);
            }

            if (active && active !== document.activeElement && activeRow?.contains(active)) {
                active.focus({ preventScroll: true });
            }

            this._observer?.takeRecords();
        },

        scheduleSync() {
            if (this._frame !== null) return;
            const schedule = typeof requestAnimationFrame === 'function'
                ? requestAnimationFrame
                : (callback) => setTimeout(callback, 0);
            this._frame = schedule(() => {
                this._frame = null;
                this._rowsDirty = false;
                this.syncRows();
            });
        },

        scheduleWindowUpdate() {
            if (this._frame !== null) return;
            const schedule = typeof requestAnimationFrame === 'function'
                ? requestAnimationFrame
                : (callback) => setTimeout(callback, 0);
            this._frame = schedule(() => {
                this._frame = null;
                if (this._rowsDirty) {
                    this._rowsDirty = false;
                    this.syncRows();
                } else {
                    this.updateWindow(true);
                }
            });
        },

        onScroll() {
            if (this._frame !== null) return;
            const schedule = typeof requestAnimationFrame === 'function'
                ? requestAnimationFrame
                : (callback) => setTimeout(callback, 0);
            this._frame = schedule(() => {
                this._frame = null;
                if (this._rowsDirty) {
                    this._rowsDirty = false;
                    this.syncRows();
                } else {
                    this.updateWindow();
                }
            });
        },
    };
}

export function registerArchitectVirtualTableRows(Alpine) {
    Alpine.data('architectVirtualTableRows', createArchitectVirtualTableRows);
}
