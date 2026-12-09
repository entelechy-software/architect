/**
 * Backs TreeSelectField. Single mode stores one key (unchanged from earlier releases); multiple mode stores keys
 * chosen by a strategy: `child` (leaves only), `parent` (the highest fully selected nodes) or `all` (every fully
 * selected node). Internally the selection is always the set of selected leaves. Disabled nodes, and nodes under
 * a disabled branch, are locked in their current state.
 */
export function normalizeTree(nodes, inheritedDisabled = false) {
    if (!Array.isArray(nodes)) return [];

    return nodes.flatMap((node) => {
        if (node === null || typeof node !== 'object' || node.key === undefined || node.key === null) return [];
        const disabled = inheritedDisabled || node.disabled === true;

        return [{ key: String(node.key), label: String(node.label ?? node.key), disabled, children: normalizeTree(node.children, disabled) }];
    });
}

export function leafNodes(node) {
    return node.children.length === 0 ? [node] : node.children.flatMap(leafNodes);
}

function walk(nodes, visit, ancestors = []) {
    nodes.forEach((node) => {
        visit(node, ancestors);
        walk(node.children, visit, [...ancestors, node]);
    });
}

export function findNode(tree, key) {
    let found = null;
    walk(tree, (node) => { if (found === null && node.key === key) found = node; });

    return found;
}

export function selectionFromValue(tree, keys) {
    const selected = new Set();
    (Array.isArray(keys) ? keys : []).forEach((key) => {
        const node = findNode(tree, String(key));
        if (node) leafNodes(node).forEach((leaf) => selected.add(leaf.key));
    });

    return selected;
}

export function nodeState(node, selected) {
    const leaves = leafNodes(node);
    const count = leaves.filter((leaf) => selected.has(leaf.key)).length;

    return count === 0 ? 'false' : (count === leaves.length ? 'true' : 'mixed');
}

export function valueFromSelection(tree, selected, strategy = 'child') {
    const keys = [];
    const visit = (nodes) => nodes.forEach((node) => {
        const state = nodeState(node, selected);
        if (state === 'false') return;
        const leaf = node.children.length === 0;
        if (state === 'true' && (strategy === 'parent' || (strategy === 'all') || leaf)) {
            if (strategy !== 'child' || leaf) keys.push(node.key);
            if (strategy === 'parent') return;
        }
        visit(node.children);
    });
    visit(tree);

    return keys;
}

export function toggleSelection(node, selected) {
    if (node.disabled) return selected;
    const next = new Set(selected);
    const editable = leafNodes(node).filter((leaf) => !leaf.disabled);
    const check = editable.some((leaf) => !next.has(leaf.key));
    editable.forEach((leaf) => (check ? next.add(leaf.key) : next.delete(leaf.key)));

    return next;
}

/** Nodes matching the term plus their ancestors, and the branches to open so matches are visible. */
export function searchTree(tree, term) {
    const needle = term.trim().toLocaleLowerCase();
    if (needle === '') return null;
    const visible = new Set();
    const expand = new Set();
    walk(tree, (node, ancestors) => {
        if (!node.label.toLocaleLowerCase().includes(needle)) return;
        visible.add(node.key);
        ancestors.forEach((ancestor) => { visible.add(ancestor.key); expand.add(ancestor.key); });
    });

    return { visible, expand };
}

export function visibleRows(tree, expanded, search = null) {
    const rows = [];
    const add = (nodes, level, parent) => {
        const shown = search ? nodes.filter((node) => search.visible.has(node.key)) : nodes;
        shown.forEach((node, index) => {
            const open = node.children.length > 0 && (expanded.has(node.key) || (search?.expand.has(node.key) ?? false));
            rows.push({ node, level, parent, setsize: shown.length, posinset: index + 1, open });
            if (open) add(node.children, level + 1, node.key);
        });
    };
    add(tree, 1, null);

    return rows;
}

export function architectTreeSelect({ value, tree = [], multiple = false, strategy = 'child', selectableBranches = false, labels = {} }) {
    const nodes = normalizeTree(tree);

    return {
        value,
        nodes,
        expanded: new Set(),
        selected: multiple ? selectionFromValue(nodes, value) : new Set(),
        query: '',
        focusKey: null,
        announcement: '',

        init() {
            if (!multiple) this.expandTo(this.value);
            else valueFromSelection(nodes, this.selected, 'child').forEach((key) => this.expandTo(key));
            this.$watch?.('value', (next) => {
                if (!multiple) return;
                const current = valueFromSelection(nodes, this.selected, strategy);
                if (JSON.stringify(current) !== JSON.stringify(next ?? [])) this.selected = selectionFromValue(nodes, next);
            });
        },

        expandTo(key) {
            if (key === null || key === undefined) return;
            walk(nodes, (node, ancestors) => {
                if (node.key === String(key)) ancestors.forEach((ancestor) => this.expanded.add(ancestor.key));
            });
            this.expanded = new Set(this.expanded);
        },

        get search() {
            return searchTree(nodes, this.query);
        },

        get rows() {
            return visibleRows(nodes, this.expanded, this.search);
        },

        get activeKey() {
            const rows = this.rows;
            if (rows.some((row) => row.node.key === this.focusKey)) return this.focusKey;
            const chosen = rows.find((row) => this.isChosen(row.node));

            return (chosen ?? rows[0])?.node.key ?? null;
        },

        canChoose(node) {
            return !node.disabled && (multiple || node.children.length === 0 || selectableBranches);
        },

        isChosen(node) {
            return multiple ? nodeState(node, this.selected) === 'true' : (this.value !== null && this.value !== undefined && String(this.value) === node.key);
        },

        checked(node) {
            return multiple ? nodeState(node, this.selected) : null;
        },

        toggleExpanded(node, open = !this.expanded.has(node.key)) {
            if (node.children.length === 0) return;
            const next = new Set(this.expanded);
            if (open) next.add(node.key);
            else next.delete(node.key);
            this.expanded = next;
        },

        activate(node) {
            this.focusKey = node.key;
            if (!this.canChoose(node)) {
                this.toggleExpanded(node);

                return;
            }
            if (!multiple) {
                this.value = node.key;
                this.announcement = (labels.selected ?? '').replace(':label', node.label);

                return;
            }
            this.selected = toggleSelection(node, this.selected);
            this.value = valueFromSelection(nodes, this.selected, strategy);
            const state = nodeState(node, this.selected);
            this.announcement = (labels[state === 'true' ? 'selected' : (state === 'mixed' ? 'partial' : 'deselected')] ?? '').replace(':label', node.label);
        },

        clear() {
            if (multiple) {
                const locked = new Set([...this.selected].filter((key) => findNode(nodes, key)?.disabled));
                this.selected = locked;
                this.value = valueFromSelection(nodes, locked, strategy);
            } else {
                this.value = null;
            }
        },

        focusRow(key) {
            this.focusKey = key;
            this.$nextTick?.(() => this.$root.querySelector(`[data-tree-key="${CSS.escape(key)}"]`)?.focus());
        },

        onKeydown(event, row) {
            const rows = this.rows;
            const index = rows.findIndex((candidate) => candidate.node.key === row.node.key);
            const rtl = getComputedStyle(event.target).direction === 'rtl';
            const key = rtl && event.key === 'ArrowLeft' ? 'ArrowRight' : (rtl && event.key === 'ArrowRight' ? 'ArrowLeft' : event.key);
            const go = (target) => { if (target) { event.preventDefault(); this.focusRow(target.node.key); } };

            if (key === 'ArrowDown') go(rows[index + 1]);
            else if (key === 'ArrowUp') go(rows[index - 1]);
            else if (key === 'Home') go(rows[0]);
            else if (key === 'End') go(rows[rows.length - 1]);
            else if (key === 'ArrowRight' && row.node.children.length > 0) {
                event.preventDefault();
                if (!row.open) this.toggleExpanded(row.node, true);
                else go(rows[index + 1]);
            } else if (key === 'ArrowLeft') {
                if (row.open) {
                    event.preventDefault();
                    this.toggleExpanded(row.node, false);
                } else {
                    go(rows.find((candidate) => candidate.node.key === row.parent));
                }
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                this.activate(row.node);
            }
        },
    };
}

export function registerArchitectTreeSelect(Alpine) {
    Alpine.data('architectTreeSelect', architectTreeSelect);
}
