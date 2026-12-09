/**
 * Shared suggestion plumbing for free-text controls: normalising host responses, local filtering and a request
 * gate that drops stale responses (only the most recent request may update the list).
 */
export function normalizeSuggestions(data) {
    const list = Array.isArray(data) ? data : (Array.isArray(data?.results) ? data.results : []);

    return list.flatMap((item) => {
        if (typeof item === 'string' || typeof item === 'number') {
            const value = String(item);

            return value === '' ? [] : [{ value, label: value, description: '' }];
        }
        if (item === null || typeof item !== 'object') return [];
        const value = item.value ?? item.key ?? item.label;
        if (value === undefined || value === null || String(value) === '') return [];

        return [{
            value: String(value),
            label: String(item.label ?? value),
            description: item.description === undefined || item.description === null ? '' : String(item.description),
        }];
    });
}

export function filterSuggestions(list, term, limit = 8) {
    const needle = term.trim().toLocaleLowerCase();
    if (needle === '') return [];

    return list.filter((item) => `${item.label} ${item.value}`.toLocaleLowerCase().includes(needle)).slice(0, limit);
}

export function createRequestGate() {
    let latest = 0;
    let controller = null;

    return {
        next() {
            controller?.abort();
            controller = typeof AbortController === 'undefined' ? null : new AbortController();
            latest += 1;

            return { id: latest, signal: controller?.signal };
        },
        isCurrent(id) {
            return id === latest;
        },
        cancel() {
            controller?.abort();
            latest += 1;
        },
    };
}

export async function fetchSuggestions(url, params, signal) {
    const target = new URL(url, window.location.href);
    Object.entries(params).forEach(([key, value]) => target.searchParams.set(key, value));
    const response = await fetch(target, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal });
    if (!response.ok) throw new Error(`Suggestions request failed with ${response.status}`);

    return normalizeSuggestions(await response.json());
}

/**
 * Backs SuggestTextField. `value` is the field's entangled Livewire value; suggestions only assist, so any text
 * is kept as typed.
 */
export function architectSuggestText({ value, suggestions = [], sourceUrl = null, minChars = 1, limit = 8, debounce = 250, labels = {} }) {
    const local = normalizeSuggestions(suggestions);

    return {
        value,
        items: [],
        open: false,
        activeIndex: -1,
        state: 'idle',
        timer: null,
        gate: createRequestGate(),

        get message() {
            if (this.state === 'loading') return labels.loading ?? '';
            if (this.state === 'error') return labels.error ?? '';
            if (this.state === 'empty') return labels.empty ?? '';
            if (this.state === 'ready') return (labels.count ?? '').replace(':count', String(this.items.length));

            return '';
        },

        onInput(text) {
            this.value = text;
            this.activeIndex = -1;
            clearTimeout(this.timer);
            if (text.trim().length < minChars) {
                this.gate.cancel();
                this.close();

                return;
            }
            if (!sourceUrl) {
                this.show(filterSuggestions(local, text, limit));

                return;
            }
            this.timer = setTimeout(() => this.load(text), debounce);
        },

        async load(text) {
            const request = this.gate.next();
            this.state = 'loading';
            this.open = true;
            try {
                const results = await fetchSuggestions(sourceUrl, { q: text }, request.signal);
                if (this.gate.isCurrent(request.id)) this.show(results.slice(0, limit));
            } catch (error) {
                if (this.gate.isCurrent(request.id) && error?.name !== 'AbortError') {
                    this.items = [];
                    this.state = 'error';
                }
            }
        },

        show(results) {
            this.items = results;
            this.state = results.length === 0 ? 'empty' : 'ready';
            this.open = true;
        },

        move(delta) {
            if (!this.open && (this.value ?? '').trim().length >= minChars) this.onInput(this.value ?? '');
            if (this.items.length === 0) return;
            this.activeIndex = this.activeIndex < 0
                ? (delta < 0 ? this.items.length - 1 : 0)
                : (this.activeIndex + delta + this.items.length) % this.items.length;
        },

        choose(item) {
            this.value = item.value;
            this.close();
        },

        onEnter(event) {
            if (this.open && this.activeIndex >= 0 && this.items[this.activeIndex]) {
                event.preventDefault();
                this.choose(this.items[this.activeIndex]);
            }
        },

        onEscape(event) {
            if (!this.open) return;
            event.preventDefault();
            this.close();
        },

        clear() {
            this.value = null;
            this.close();
            this.$refs?.input?.focus();
        },

        close() {
            clearTimeout(this.timer);
            this.gate.cancel();
            this.open = false;
            this.items = [];
            this.activeIndex = -1;
            this.state = 'idle';
        },
    };
}

export function registerArchitectSuggestText(Alpine) {
    Alpine.data('architectSuggestText', architectSuggestText);
}
