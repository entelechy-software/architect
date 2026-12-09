/**
 * Backs DualListboxField. The value stays an array of selected keys in the order they were added. Each pane is a
 * multi-select listbox with search and incremental paging, so large option lists only render a page at a time.
 * Disabled items are locked in the pane they start in.
 */
export function normalizeTransferOptions(options = {}, descriptions = {}, disabled = []) {
    const locked = new Set(disabled.map(String));

    return Object.entries(options).map(([key, label]) => ({
        key: String(key),
        label: String(label),
        description: descriptions[key] === undefined || descriptions[key] === null ? '' : String(descriptions[key]),
        disabled: locked.has(String(key)),
    }));
}

export function matchesTransferQuery(option, query) {
    const needle = query.trim().toLocaleLowerCase();

    return needle === '' || `${option.label} ${option.description}`.toLocaleLowerCase().includes(needle);
}

export function architectDualListbox({ value, id = 'transfer', options = {}, descriptions = {}, disabled = [], pageSize = 50, labels = {} }) {
    const all = normalizeTransferOptions(options, descriptions, disabled);
    const byKey = new Map(all.map((option) => [option.key, option]));
    const pane = () => ({ query: '', pages: 1, highlighted: [], active: -1 });

    return {
        value,
        panes: { available: pane(), selected: pane() },
        announcement: '',

        get selectedKeys() {
            return Array.isArray(this.value) ? this.value.map(String) : [];
        },

        matching(name) {
            const chosen = new Set(this.selectedKeys);
            const source = name === 'available'
                ? all.filter((option) => !chosen.has(option.key))
                : this.selectedKeys.map((key) => byKey.get(key) ?? { key, label: key, description: '', disabled: false });

            return source.filter((option) => matchesTransferQuery(option, this.panes[name].query));
        },

        items(name) {
            return this.matching(name).slice(0, pageSize * this.panes[name].pages);
        },

        hasMore(name) {
            return this.matching(name).length > this.items(name).length;
        },

        summary(name) {
            return (labels.summary ?? '').replace(':shown', String(this.items(name).length)).replace(':total', String(this.matching(name).length));
        },

        showMore(name) {
            this.panes[name].pages += 1;
        },

        search(name, query) {
            this.panes[name].query = query;
            this.panes[name].pages = 1;
            this.panes[name].active = -1;
            this.panes[name].highlighted = this.panes[name].highlighted.filter((key) => this.matching(name).some((option) => option.key === key));
        },

        isHighlighted(name, key) {
            return this.panes[name].highlighted.includes(key);
        },

        toggleHighlight(name, option) {
            if (option.disabled) return;
            const current = this.panes[name].highlighted;
            this.panes[name].highlighted = current.includes(option.key) ? current.filter((key) => key !== option.key) : [...current, option.key];
            this.panes[name].active = this.items(name).findIndex((item) => item.key === option.key);
        },

        transfer(name, keys) {
            const movable = keys.filter((key) => !byKey.get(key)?.disabled);
            if (movable.length === 0) return;
            this.value = name === 'available'
                ? [...this.selectedKeys, ...movable.filter((key) => !this.selectedKeys.includes(key))]
                : this.selectedKeys.filter((key) => !movable.includes(key));
            this.panes[name].highlighted = this.panes[name].highlighted.filter((key) => !movable.includes(key));
            this.panes[name].active = Math.min(this.panes[name].active, this.items(name).length - 1);
            this.announcement = (labels[name === 'available' ? 'added' : 'removed'] ?? '').replace(':count', String(movable.length));
        },

        moveHighlighted(name) {
            this.transfer(name, this.panes[name].highlighted);
        },

        moveAll(name) {
            this.transfer(name, this.matching(name).map((option) => option.key));
        },

        optionId(name, index) {
            return `${id}-${name}-${index}`;
        },

        onKeydown(event, name) {
            const items = this.items(name);
            const state = this.panes[name];
            const go = (index) => {
                event.preventDefault();
                if (items.length === 0) return;
                state.active = Math.max(0, Math.min(items.length - 1, index));
                this.$nextTick?.(() => document.getElementById(this.optionId(name, state.active))?.scrollIntoView?.({ block: 'nearest' }));
            };

            if (event.key === 'ArrowDown') go(state.active + 1);
            else if (event.key === 'ArrowUp') go(state.active < 0 ? items.length - 1 : state.active - 1);
            else if (event.key === 'Home') go(0);
            else if (event.key === 'End') go(items.length - 1);
            else if (event.key === ' ' && items[state.active]) {
                event.preventDefault();
                this.toggleHighlight(name, items[state.active]);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (state.highlighted.length > 0) this.moveHighlighted(name);
                else if (items[state.active]) this.transfer(name, [items[state.active].key]);
            } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'a') {
                event.preventDefault();
                state.highlighted = items.filter((option) => !option.disabled).map((option) => option.key);
            }
        },
    };
}

export function registerArchitectDualListbox(Alpine) {
    Alpine.data('architectDualListbox', architectDualListbox);
}
