/**
 * Backs PathChoiceField: multi-column hierarchical path selection. Values are arrays of node keys from the root
 * (single) or arrays of such paths (multiple). Lazily loaded children are cached by their full parent path.
 */
const ICON = /^[a-z0-9 _-]+$/i;

export function normalizePathNodes(nodes) {
    if (!Array.isArray(nodes)) return [];

    return nodes.flatMap((node) => {
        if (node === null || typeof node !== 'object') return [];
        const key = node.key ?? node.value;
        if (key === undefined || key === null || String(key) === '') return [];
        const children = Array.isArray(node.children) ? normalizePathNodes(node.children) : null;

        return [{
            key: String(key),
            label: String(node.label ?? key),
            description: node.description ? String(node.description) : '',
            icon: typeof node.icon === 'string' && ICON.test(node.icon) ? node.icon : '',
            badge: node.badge ? String(node.badge) : '',
            disabled: node.disabled === true,
            children,
            lazy: children === null && node.lazy === true,
        }];
    });
}

export const pathId = (path) => JSON.stringify(path.map(String));

/** Records nodes and any nested children in a cache keyed by the parent path. */
export function collectPathNodes(nodes, path, into = {}) {
    into[pathId(path)] = nodes;
    nodes.forEach((node) => { if (Array.isArray(node.children)) collectPathNodes(node.children, [...path, node.key], into); });

    return into;
}

export function isBranch(node) {
    return node.lazy || (Array.isArray(node.children) && node.children.length > 0);
}

/** Every reachable path among loaded nodes whose labels match the term; disabled ancestry is excluded. */
export function searchPaths(cache, term, { selectableBranches = false, limit = 50 } = {}) {
    const needle = term.trim().toLocaleLowerCase();
    if (needle === '') return [];
    const results = [];
    const walk = (nodes, path, labels) => {
        for (const node of nodes ?? []) {
            if (results.length >= limit || node.disabled) continue;
            const nextPath = [...path, node.key];
            const nextLabels = [...labels, node.label];
            const branch = isBranch(node);
            if ((!branch || selectableBranches) && nextLabels.join(' ').toLocaleLowerCase().includes(needle)) {
                results.push({ path: nextPath, labels: nextLabels });
            }
            if (branch) walk(cache[pathId(nextPath)], nextPath, nextLabels);
        }
    };
    walk(cache[pathId([])], [], []);

    return results;
}

export function architectPathChoice({
    value, tree = [], multiple = false, selectableBranches = false, childrenUrl = null,
    selectedLabels = {}, separator = ' / ', labels = {},
}) {
    const cache = collectPathNodes(normalizePathNodes(tree), []);

    return {
        value,
        cache,
        knownLabels: { ...selectedLabels },
        activePath: [],
        loading: {},
        query: '',
        announcement: '',

        get paths() {
            if (multiple) return Array.isArray(this.value) ? this.value.filter(Array.isArray) : [];

            return Array.isArray(this.value) && this.value.length > 0 ? [this.value] : [];
        },

        get columns() {
            const columns = [{ level: 0, parent: [], nodes: this.cache[pathId([])] ?? [] }];
            this.activePath.forEach((key, index) => {
                const parent = this.activePath.slice(0, index + 1);
                const node = (columns[index].nodes ?? []).find((candidate) => candidate.key === key);
                if (node && isBranch(node)) {
                    columns.push({ level: index + 1, parent, nodes: this.cache[pathId(parent)] ?? [], state: this.loading[pathId(parent)] ?? null });
                }
            });

            return columns;
        },

        get results() {
            return searchPaths(this.cache, this.query, { selectableBranches });
        },

        isBranch,

        isActive(level, key) {
            return this.activePath[level] === key;
        },

        isSelected(path) {
            return this.paths.some((selected) => pathId(selected) === pathId(path));
        },

        canChoose(node) {
            return !node.disabled && (!isBranch(node) || selectableBranches);
        },

        labelFor(path) {
            const id = pathId(path);
            if (this.knownLabels[id]) return this.knownLabels[id].join(separator);
            const names = [];
            let nodes = this.cache[pathId([])];
            for (let index = 0; index < path.length; index += 1) {
                const node = (nodes ?? []).find((candidate) => candidate.key === String(path[index]));
                if (!node) return path.join(separator);
                names.push(node.label);
                nodes = this.cache[pathId(path.slice(0, index + 1))];
            }

            return names.join(separator);
        },

        async activate(level, node) {
            if (node.disabled) return;
            const path = [...this.activePath.slice(0, level), node.key];
            if (!isBranch(node)) {
                this.activePath = path.slice(0, -1);
                this.choose(path);

                return;
            }
            this.activePath = path;
            if (node.lazy && this.cache[pathId(path)] === undefined) await this.load(path);
        },

        async load(path) {
            const id = pathId(path);
            if (!childrenUrl) {
                this.loading = { ...this.loading, [id]: 'error' };

                return;
            }
            this.loading = { ...this.loading, [id]: 'loading' };
            this.announcement = labels.loading ?? '';
            try {
                const target = new URL(childrenUrl, window.location.href);
                target.searchParams.set('parent', path[path.length - 1]);
                path.forEach((key) => target.searchParams.append('path[]', key));
                const response = await fetch(target, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error(`Children request failed with ${response.status}`);
                const body = await response.json();
                const nodes = normalizePathNodes(Array.isArray(body) ? body : body?.results);
                this.cache = { ...this.cache, ...collectPathNodes(nodes, path) };
                const { [id]: _done, ...rest } = this.loading;
                this.loading = rest;
                this.announcement = (labels.loaded ?? '').replace(':count', String(nodes.length));
            } catch {
                this.loading = { ...this.loading, [id]: 'error' };
                this.announcement = labels.error ?? '';
            }
        },

        retry(path) {
            return this.load(path);
        },

        rememberLabels(path, names) {
            this.knownLabels = { ...this.knownLabels, [pathId(path)]: names };
        },

        choose(path, names = null) {
            const copy = path.map(String);
            if (names) this.rememberLabels(copy, names);
            else this.rememberLabels(copy, this.labelFor(copy).split(separator));
            if (!multiple) {
                this.value = copy;
                this.announcement = (labels.chosen ?? '').replace(':path', this.labelFor(copy));

                return;
            }
            if (this.isSelected(copy)) {
                this.remove(copy);

                return;
            }
            this.value = [...this.paths, copy];
            this.announcement = (labels.chosen ?? '').replace(':path', this.labelFor(copy));
        },

        chooseResult(result) {
            this.choose(result.path, result.labels);
            this.query = '';
        },

        remove(path) {
            const label = this.labelFor(path);
            this.value = multiple ? this.paths.filter((selected) => pathId(selected) !== pathId(path)) : null;
            this.announcement = (labels.removed ?? '').replace(':path', label);
        },

        clear() {
            this.value = multiple ? [] : null;
            this.activePath = [];
        },

        onKeydown(event, level, index) {
            const rtl = getComputedStyle(event.target).direction === 'rtl';
            const forward = rtl ? 'ArrowLeft' : 'ArrowRight';
            const back = rtl ? 'ArrowRight' : 'ArrowLeft';
            const focus = (columnLevel, optionIndex) => {
                const target = this.$root.querySelector(`[data-path-level="${columnLevel}"][data-path-index="${optionIndex}"]`);
                target?.focus();
            };
            const count = (this.columns[level]?.nodes ?? []).length;
            if (event.key === 'ArrowDown') { event.preventDefault(); focus(level, Math.min(count - 1, index + 1)); }
            if (event.key === 'ArrowUp') { event.preventDefault(); focus(level, Math.max(0, index - 1)); }
            if (event.key === 'Home') { event.preventDefault(); focus(level, 0); }
            if (event.key === 'End') { event.preventDefault(); focus(level, count - 1); }
            if (event.key === forward) {
                const node = this.columns[level]?.nodes?.[index];
                if (node && isBranch(node) && !node.disabled) {
                    event.preventDefault();
                    Promise.resolve(this.activate(level, node)).then(() => this.$nextTick(() => focus(level + 1, 0)));
                }
            }
            if (event.key === back && level > 0) {
                event.preventDefault();
                const parentIndex = (this.columns[level - 1]?.nodes ?? []).findIndex((node) => node.key === this.activePath[level - 1]);
                focus(level - 1, Math.max(0, parentIndex));
            }
        },
    };
}

export function registerArchitectPathChoice(Alpine) {
    Alpine.data('architectPathChoice', architectPathChoice);
}
