import { architectRemoteLoader } from './architectRemoteOptions.js';

/**
 * Command menu and combobox: a filterable list driven from one text input.
 *
 * Used by <x-architect::command-menu> and <x-architect::combobox>. Focus stays in the input; the highlighted option is
 * exposed with aria-activedescendant. By default filtering is local to the options the server rendered. With a `source` URL the
 * options come from the server as the reader types (see architectRemoteOptions.js); the server then does the filtering.
 */

const WORD_START = /[\s\-_/.:]/;

/**
 * How well `query` matches an option, 0 for no match. Every whitespace-separated word of the query must match the label
 * or its keywords; a word at the start of the label scores most, then a word start, then anywhere, then keywords. Pure.
 */
export function architectCommandScore(query, label, keywords = '') {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length === 0) return 1;
    const text = label.toLowerCase();
    const extra = String(keywords).toLowerCase();
    let total = 0;

    for (const word of words) {
        const at = text.indexOf(word);
        let score = 0;
        if (at === 0) score = 100;
        else if (at > 0 && WORD_START.test(text[at - 1])) score = 80;
        else if (at > 0) score = 50;
        else if (extra.includes(word)) score = 30;
        if (score === 0) return 0;
        total += score;
    }

    return total / words.length;
}

/**
 * The options that match, best first (the original order breaks ties). An empty query keeps every option in order.
 *
 * @param {Array<{label: string, keywords?: string}>} items
 * @param {string} query
 */
export function architectCommandFilter(items, query) {
    if (query.trim() === '') return items.slice();

    return items
        .map((item, position) => ({ item, position, score: architectCommandScore(query, item.label, item.keywords ?? '') }))
        .filter((entry) => entry.score > 0)
        .sort((a, b) => b.score - a.score || a.position - b.position)
        .map((entry) => entry.item);
}

/** Groups matching options by their `group`, in order of first appearance; ungrouped options come first. */
export function architectCommandGroups(items) {
    const groups = [];
    items.forEach((item) => {
        const label = item.group ?? '';
        let group = groups.find((entry) => entry.label === label);
        if (!group) {
            group = { label, items: [] };
            groups.push(group);
        }
        group.items.push(item);
    });

    return groups.sort((a, b) => (a.label === '' ? -1 : 0) - (b.label === '' ? -1 : 0));
}

/** The active index after a key, among `count` options, skipping disabled ones. Pure. */
export function architectCommandMove(key, active, enabled) {
    const indexes = enabled.map((flag, index) => (flag ? index : -1)).filter((index) => index !== -1);
    if (indexes.length === 0) return -1;
    const position = indexes.indexOf(active);
    if (key === 'Home') return indexes[0];
    if (key === 'End') return indexes[indexes.length - 1];
    if (key === 'ArrowDown') return indexes[position === -1 ? 0 : (position + 1) % indexes.length];
    if (key === 'ArrowUp') return indexes[position === -1 ? indexes.length - 1 : (position - 1 + indexes.length) % indexes.length];

    return active;
}

const resultsText = (labels, count) => {
    if (count === 0) return labels.empty ?? '';

    return (count === 1 ? (labels.result ?? ':count') : (labels.results ?? ':count')).replace(':count', String(count));
};

let counter = 0;
const nextId = (prefix) => `${prefix}-${++counter}`;

/**
 * State shared by both components for where the options come from. Without a source the pool is the rendered options,
 * filtered locally. With one, the pool is whatever the server last answered (the rendered options until the reader has typed
 * enough), and it is shown as given: the server did the filtering.
 */
function createPool({ items, source, param, minChars, debounce, labels, refresh, setStatus }) {
    const loader = source ? architectRemoteLoader({ source, param, debounce }) : null;

    return {
        remote: loader !== null,
        results: null,
        known: new Map(items.map((item) => [item.value, item.label])),

        // Returns true when the list should be taken as is (remote, answered by the server).
        search(query) {
            if (loader === null) return false;
            if (query.trim().length < minChars) {
                loader.cancel();
                this.results = null;
                setStatus(query.trim() === '' ? 'idle' : 'hint');
                return true;
            }
            loader.request(query, (state) => {
                if (state.status === 'ready') {
                    this.results = state.options;
                    state.options.forEach((option) => this.known.set(option.value, option.label));
                }
                setStatus(state.status);
                refresh();
            });

            return true;
        },

        options(query) {
            if (loader === null) return architectCommandFilter(items, query);

            return this.results ?? items;
        },

        stop() {
            loader?.cancel();
        },
    };
}

const statusText = (labels, status, minChars) => {
    if (status === 'loading') return labels.loading ?? '';
    if (status === 'error') return labels.error ?? '';
    if (status === 'hint') return (labels.hint ?? ':count').replace(':count', String(minChars));

    return '';
};

export function architectCommand({ name = '', items = [], source = null, param = 'q', minChars = 1, debounce = 250, labels = {} } = {}) {
    const id = nextId('arch-command');
    let pool = null;

    return {
        id,
        query: '',
        active: -1,
        flat: [],
        status: 'idle',
        announcement: '',

        init() {
            pool = createPool({ items, source, param, minChars, debounce, labels, refresh: () => this.refresh(false), setStatus: (status) => { this.status = status; } });
            this.refresh();
        },

        get statusMessage() {
            return statusText(labels, this.status, minChars);
        },

        // "No results" only once there is something to have searched for.
        get isEmpty() {
            return this.flat.length === 0 && this.statusMessage === '' && !(pool?.remote && this.query.trim() === '');
        },

        // The visible options flat, in the order they are displayed, so the active index and the ids stay stable while filtering.
        refresh(announce = true) {
            this.flat = architectCommandGroups(pool.options(this.query)).flatMap((group) => group.items);
            this.active = this.flat.findIndex((item) => !item.disabled);
            const busy = this.status === 'loading' || this.status === 'error' || this.status === 'hint';
            this.announcement = busy ? statusText(labels, this.status, minChars) : (announce || pool.remote ? resultsText(labels, this.flat.length) : this.announcement);
        },

        input() {
            if (pool.search(this.query)) this.refresh(false);
            else this.refresh();
        },

        get groups() {
            return architectCommandGroups(this.flat).map((group) => ({ ...group, items: group.items.map((item) => ({ item, index: this.flat.indexOf(item) })) }));
        },

        optionId(index) {
            return `${id}-option-${index}`;
        },

        key(event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                if (this.active >= 0) this.choose(this.flat[this.active]);
            } else if (event.key === 'Escape') {
                if (this.query !== '') {
                    event.preventDefault();
                    event.stopPropagation();
                    this.query = '';
                    this.input();
                }
            } else if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                event.preventDefault();
                this.active = architectCommandMove(event.key, this.active, this.flat.map((item) => !item.disabled));
                this.$nextTick(() => this.$root.querySelector(`#${this.optionId(this.active)}`)?.scrollIntoView({ block: 'nearest' }));
            }
        },

        choose(item) {
            if (!item || item.disabled) return;
            if (item.href) {
                window.location.assign(item.href);
                return;
            }
            this.$dispatch('architect:command:select', { name, value: item.value });
            if (item.event) window.dispatchEvent(new CustomEvent(item.event, { detail: { name, value: item.value } }));
        },

        destroy() {
            pool?.stop();
        },
    };
}

export function architectOptionCombobox({ name = '', items = [], value = null, multiple = false, allowCustom = false, source = null, param = 'q', minChars = 1, debounce = 250, labels = {} } = {}) {
    const id = nextId('arch-combobox');
    let pool = null;
    const labelOf = (selected) => pool?.known.get(selected) ?? selected;

    return {
        id,
        open: false,
        query: '',
        active: -1,
        flat: [],
        status: 'idle',
        selected: multiple ? [...(value ?? [])] : (value ?? null),
        announcement: '',

        init() {
            pool = createPool({ items, source, param, minChars, debounce, labels, refresh: () => this.refresh(false), setStatus: (status) => { this.status = status; } });
            if (!multiple && this.selected !== null) this.query = labelOf(this.selected);
            this.refresh(false);
        },

        get statusMessage() {
            return statusText(labels, this.status, minChars);
        },

        // "No results" only once there is something to have searched for.
        get isEmpty() {
            return this.flat.length === 0 && this.statusMessage === '' && !(pool?.remote && this.query.trim() === '');
        },

        refresh(announce = true) {
            // In single mode an untouched input showing the chosen label should list everything, not just that label.
            const untouched = !multiple && this.selected !== null && this.query === labelOf(this.selected);
            this.flat = architectCommandGroups(pool.options(untouched ? '' : this.query)).flatMap((group) => group.items);
            this.active = this.flat.findIndex((item) => !item.disabled);
            const busy = this.status === 'loading' || this.status === 'error' || this.status === 'hint';
            if (busy) this.announcement = statusText(labels, this.status, minChars);
            else if (announce) this.announcement = resultsText(labels, this.flat.length);
        },

        get groups() {
            return architectCommandGroups(this.flat).map((group) => ({ ...group, items: group.items.map((item) => ({ item, index: this.flat.indexOf(item) })) }));
        },

        get chips() {
            return multiple ? this.selected.map((entry) => ({ value: entry, label: labelOf(entry) })) : [];
        },

        optionId(index) {
            return `${id}-option-${index}`;
        },

        isSelected(item) {
            return multiple ? this.selected.includes(item.value) : this.selected === item.value;
        },

        show() {
            this.open = true;
        },

        input() {
            this.open = true;
            const untouched = !multiple && this.selected !== null && this.query === labelOf(this.selected);
            if (pool.search(untouched ? '' : this.query)) this.refresh(false);
            else this.refresh();
        },

        key(event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!this.open) {
                    this.open = true;
                    return;
                }
                this.active = architectCommandMove(event.key, this.active, this.flat.map((item) => !item.disabled));
                this.$nextTick(() => this.$root.querySelector(`#${this.optionId(this.active)}`)?.scrollIntoView({ block: 'nearest' }));
            } else if (event.key === 'Home' || event.key === 'End') {
                if (this.open) {
                    event.preventDefault();
                    this.active = architectCommandMove(event.key, this.active, this.flat.map((item) => !item.disabled));
                }
            } else if (event.key === 'Enter') {
                if (this.open && this.active >= 0) {
                    event.preventDefault();
                    this.choose(this.flat[this.active]);
                } else if (allowCustom && this.query.trim() !== '') {
                    event.preventDefault();
                    this.addCustom();
                }
            } else if (event.key === 'Escape') {
                if (this.open) {
                    event.preventDefault();
                    event.stopPropagation();
                    this.close();
                }
            } else if (event.key === 'Backspace' && multiple && this.query === '' && this.selected.length > 0) {
                this.remove(this.selected[this.selected.length - 1]);
            }
        },

        choose(item) {
            if (!item || item.disabled) return;
            pool.known.set(item.value, item.label);
            if (multiple) {
                this.selected = this.isSelected(item) ? this.selected.filter((entry) => entry !== item.value) : [...this.selected, item.value];
                this.query = '';
                this.input();
            } else {
                this.selected = item.value;
                this.query = item.label;
                this.open = false;
            }
            this.$dispatch('architect:combobox:change', { name, value: this.selected });
        },

        addCustom() {
            const text = this.query.trim();
            if (multiple) {
                if (!this.selected.includes(text)) this.selected = [...this.selected, text];
                this.query = '';
                this.input();
            } else {
                this.selected = text;
                this.open = false;
            }
            this.$dispatch('architect:combobox:change', { name, value: this.selected });
        },

        remove(entry) {
            this.selected = this.selected.filter((value) => value !== entry);
            this.$dispatch('architect:combobox:change', { name, value: this.selected });
        },

        // Leaving the control settles the text: a chosen label stays, anything else is dropped unless it is allowed as is.
        close() {
            this.open = false;
            if (!multiple) {
                if (allowCustom && this.query.trim() !== '' && this.query !== labelOf(this.selected)) this.selected = this.query.trim();
                else this.query = this.selected === null ? '' : labelOf(this.selected);
            } else if (!allowCustom) this.query = '';
            pool.search('');
            this.refresh(false);
        },

        focusout(event) {
            if (!this.$root.contains(event.relatedTarget)) this.close();
        },

        fields() {
            if (multiple) return this.selected.map((entry) => ({ name: `${name}[]`, value: entry }));

            return this.selected === null || this.selected === '' ? [] : [{ name, value: this.selected }];
        },

        destroy() {
            pool?.stop();
        },
    };
}

export function registerArchitectCommand(Alpine) {
    Alpine.data('architectCommand', architectCommand);
    // Not 'architectCombobox': the forms lookup component already has that name.
    Alpine.data('architectOptionCombobox', architectOptionCombobox);
}
