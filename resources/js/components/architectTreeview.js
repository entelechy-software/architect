const ITEM = '[role="treeitem"]';

/**
 * Which rows of a flat, depth-first tree are visible: a row shows only when every ancestor is expanded.
 *
 * @param {Array<number>}         levels    aria-level of each row (1 for a root).
 * @param {Array<boolean|null>}   expanded  true / false for a row with children, null for a leaf.
 * @returns {Array<boolean>}
 */
export function architectTreeVisibility(levels, expanded) {
    let closedAt = null;

    return levels.map((level, i) => {
        if (closedAt !== null && level <= closedAt) closedAt = null;

        const visible = closedAt === null;
        if (visible && expanded[i] === false) closedAt = level;

        return visible;
    });
}

/**
 * What a key press does, per the WAI-ARIA tree pattern. `visible` is the indexes of the rows on screen, `index` the focused
 * row (an index into the full list). Returns {type: 'focus', index}, {type: 'expand'}, {type: 'collapse'}, {type: 'select'},
 * {type: 'expandSiblings'}, or null when the key is not ours.
 *
 * @param {string}                key
 * @param {number}                index
 * @param {Array<number>}         levels
 * @param {Array<boolean|null>}   expanded
 * @param {Array<number>}         visible
 */
export function architectTreeKey(key, index, levels, expanded, visible) {
    const at = visible.indexOf(index);
    if (at === -1) return null;

    switch (key) {
        case 'ArrowDown':
            return at < visible.length - 1 ? { type: 'focus', index: visible[at + 1] } : null;
        case 'ArrowUp':
            return at > 0 ? { type: 'focus', index: visible[at - 1] } : null;
        case 'Home':
            return { type: 'focus', index: visible[0] };
        case 'End':
            return { type: 'focus', index: visible[visible.length - 1] };
        case 'ArrowRight':
            if (expanded[index] === false) return { type: 'expand' };
            if (expanded[index] === true && at < visible.length - 1 && levels[visible[at + 1]] > levels[index]) return { type: 'focus', index: visible[at + 1] };
            return null;
        case 'ArrowLeft': {
            if (expanded[index] === true) return { type: 'collapse' };
            for (let i = index - 1; i >= 0; i--) {
                if (levels[i] < levels[index]) return visible.includes(i) ? { type: 'focus', index: i } : null;
            }
            return null;
        }
        case 'Enter':
        case ' ':
            return { type: 'select' };
        case '*':
            return { type: 'expandSiblings' };
        default:
            return null;
    }
}

/**
 * Type-ahead: the visible row after `from` (wrapping) whose label starts with what was typed. Typing the same letter again
 * cycles through the rows that start with it.
 *
 * @param {Array<string>} labels
 * @param {Array<number>} visible
 * @param {number}        from     Index of the focused row.
 * @param {string}        typed
 * @returns {number|null}
 */
export function architectTreeTypeahead(labels, visible, from, typed) {
    if (typed === '') return null;

    const needle = typed.toLowerCase();
    const cycling = [...needle].every((c) => c === needle[0]);
    const text = cycling ? needle[0] : needle;
    const start = visible.indexOf(from);

    for (let step = cycling ? 1 : 0; step <= visible.length; step++) {
        const candidate = visible[(start + step + visible.length) % visible.length];
        if (candidate !== undefined && labels[candidate].toLowerCase().startsWith(text)) return candidate;
    }

    return null;
}

const fill = (template, values) => template.replace(/:(\w+)/g, (match, name) => (name in values ? String(values[name]) : match));

/**
 * A tree of flat `role="treeitem"` rows (see Architect::treeview()). Expanded state lives in each row's `aria-expanded`,
 * so the DOM is the single source of truth. Rows are shown or hidden from that state; nothing here touches the server except
 * `onSelect(id)` when a node is chosen and the tree has a server callback.
 *
 * @param {Object}   options
 * @param {?string}  options.name          Sent as `detail.name` of the `architect:treeview:select` window event.
 * @param {boolean}  options.serverSelect  Whether choosing a node should call `onSelect`.
 * @param {Function} options.onSelect
 * @param {number}   options.typeaheadDelay
 */
export function architectTreeview({ name = null, serverSelect = false, onSelect = async () => true, messages = {}, typeaheadDelay = 600 } = {}) {
    return {
        typed: '',
        typedTimer: null,

        init() {
            this.tree = this.$refs.tree ?? null;
            if (!this.tree) {
                this.announce(messages.empty);
                return;
            }

            this.tree.addEventListener('click', (event) => this.onClick(event));
            this.tree.addEventListener('keydown', (event) => this.onKey(event));
            this.refresh();
        },

        announce(message) {
            if (typeof message !== 'string' || !this.$refs.status || this.$refs.status.textContent === message) return;
            this.$refs.status.textContent = message;
        },

        destroy() {
            clearTimeout(this.typedTimer);
        },

        rows() {
            return Array.from(this.tree.querySelectorAll(ITEM));
        },

        state(rows = this.rows()) {
            return {
                rows,
                levels: rows.map((row) => Number(row.getAttribute('aria-level'))),
                expanded: rows.map((row) => (row.hasAttribute('aria-expanded') ? row.getAttribute('aria-expanded') === 'true' : null)),
            };
        },

        /** Shows and hides rows to match the expanded state, and keeps one row reachable with Tab. */
        refresh() {
            const { rows, levels, expanded } = this.state();
            const visible = architectTreeVisibility(levels, expanded);
            rows.forEach((row, i) => { row.hidden = !visible[i]; });
            this.announce(rows.length === 0
                ? messages.empty
                : typeof messages.count === 'string'
                    ? fill(messages.count, { count: visible.filter(Boolean).length })
                    : null);

            const current = rows.find((row) => row.tabIndex === 0);
            if (!current || current.hidden) {
                const target = rows.find((row) => row.getAttribute('aria-selected') === 'true' && !row.hidden) ?? rows.find((row) => !row.hidden);
                rows.forEach((row) => row.setAttribute('tabindex', '-1'));
                target?.setAttribute('tabindex', '0');
            }
        },

        setExpanded(row, open) {
            if (!row.hasAttribute('aria-expanded')) return;
            row.setAttribute('aria-expanded', String(open));
            this.refresh();
        },

        expandAll() {
            this.rows().forEach((row) => { if (row.hasAttribute('aria-expanded')) row.setAttribute('aria-expanded', 'true'); });
            this.refresh();
        },

        collapseAll() {
            const rows = this.rows();
            const focused = rows.find((row) => row === document.activeElement || row.contains(document.activeElement));
            rows.forEach((row) => { if (row.hasAttribute('aria-expanded')) row.setAttribute('aria-expanded', 'false'); });
            this.refresh();

            // Focus was inside a branch that just closed: bring it to the top-level ancestor so it is not lost.
            if (focused?.hidden) this.focusRow(this.rows().find((row) => !row.hidden && row.dataset.treeId === this.rootOf(focused)));
        },

        rootOf(row) {
            let cursor = row;
            while (cursor?.dataset.treeParent) cursor = this.tree.querySelector(`${ITEM}[data-tree-id="${CSS.escape(cursor.dataset.treeParent)}"]`);

            return cursor?.dataset.treeId;
        },

        focusRow(row) {
            if (!row) return;
            this.rows().forEach((other) => other.setAttribute('tabindex', other === row ? '0' : '-1'));
            row.focus();
        },

        select(row) {
            this.rows().forEach((other) => other.setAttribute('aria-selected', String(other === row)));
            this.focusRow(row);

            const id = row.dataset.treeId;
            window.dispatchEvent(new CustomEvent('architect:treeview:select', { detail: { id, name, label: row.dataset.treeLabel ?? '' } }));
            if (serverSelect) onSelect(id);
        },

        onClick(event) {
            const row = event.target.closest?.(ITEM);
            if (!row) return;

            if (event.target.closest('[data-tree-toggle]')) {
                this.setExpanded(row, row.getAttribute('aria-expanded') !== 'true');
                this.focusRow(row);
                return;
            }

            this.select(row);
        },

        onKey(event) {
            if (event.altKey || event.ctrlKey || event.metaKey) return;

            const row = event.target.closest?.(ITEM);
            if (!row || event.target !== row) return;

            const { rows, levels, expanded } = this.state();
            const visible = architectTreeVisibility(levels, expanded).flatMap((v, i) => (v ? [i] : []));
            const index = rows.indexOf(row);

            let action = architectTreeKey(event.key, index, levels, expanded, visible);

            if (!action && event.key.length === 1 && event.key !== ' ' && event.key !== '*') {
                clearTimeout(this.typedTimer);
                this.typed += event.key;
                this.typedTimer = setTimeout(() => { this.typed = ''; }, typeaheadDelay);
                const hit = architectTreeTypeahead(rows.map((r) => r.dataset.treeLabel ?? ''), visible, index, this.typed);
                if (hit !== null) action = { type: 'focus', index: hit };
                else return;
            }

            if (!action) return;
            event.preventDefault();

            switch (action.type) {
                case 'focus':
                    this.focusRow(rows[action.index]);
                    break;
                case 'expand':
                    this.setExpanded(row, true);
                    break;
                case 'collapse':
                    this.setExpanded(row, false);
                    break;
                case 'select':
                    this.select(row);
                    break;
                case 'expandSiblings':
                    rows.forEach((other, i) => { if (levels[i] === levels[index] && other.dataset.treeParent === row.dataset.treeParent) this.setExpanded(other, true); });
                    break;
            }
        },
    };
}

export function registerArchitectTreeview(Alpine) {
    Alpine.data('architectTreeview', architectTreeview);
}
