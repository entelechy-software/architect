/**
 * AJAX combobox behind the table's lookup controls: the create/edit form field, the inline cell editor, the lookup
 * and multi-tag filters and the import preview. Those views call `architectCombobox({ url, value, onChange })`;
 * the forms LookupField calls it with `wireField` instead and gets its own component (see architectForms.js).
 *
 * Options come from the lookup endpoint as `[{ id, text }]`; `?q=` searches and `?id=` resolves the label of a
 * value the server set.
 *
 * @param {Object}   options
 * @param {string}   options.url          Lookup endpoint, which may already carry a query string.
 * @param {*}        options.value        Current id, or a list of ids when `multiple`.
 * @param {boolean}  options.multiple     Whether several values can be chosen.
 * @param {string}   options.placeholder  Text for the empty trigger.
 * @param {Function} options.onChange     Called, with the component as `this`, with the new id (or ids).
 */
export function architectLookupCombobox({ url = '', value = null, multiple = false, placeholder = '', onChange = null } = {}) {
    const normalise = (v) => (v === null || v === undefined || v === '' ? null : String(v));
    const normaliseList = (v) => (Array.isArray(v) ? v : (v === null || v === undefined || v === '' ? [] : [v]))
        .map((item) => normalise(typeof item === 'object' && item !== null ? (item.val ?? item.id) : item))
        .filter((item) => item !== null);

    return {
        open: false,
        query: '',
        options: [],
        loading: false,
        activeIdx: -1,
        multiple,
        placeholder,
        selected: multiple ? normaliseList(value) : normalise(typeof value === 'object' && value !== null ? (value.val ?? value.id) : value),
        _labels: {},
        _url: url,
        _debounce: null,
        _request: 0,
        _positionDropdown: null,

        init() {
            this._resolveLabels();
            this._positionDropdown = () => this.positionDropdown();
            window.addEventListener('resize', this._positionDropdown);
            window.addEventListener('scroll', this._positionDropdown, true);
        },

        destroy() {
            clearTimeout(this._debounce);
            window.removeEventListener('resize', this._positionDropdown);
            window.removeEventListener('scroll', this._positionDropdown, true);
            this.open = false;
            this.syncDropdown();
        },

        /**
         * Shows or hides a dropdown rendered as a manual popover (in the top layer, so no modal or scrolling
         * ancestor clips it). A dropdown without the popover attribute is shown by its own x-show instead.
         */
        syncDropdown() {
            const dropdown = this.$refs?.dropdown;
            if (!dropdown || !dropdown.hasAttribute?.('popover') || typeof dropdown.showPopover !== 'function') return;
            if (this.open) {
                if (!dropdown.matches(':popover-open')) dropdown.showPopover();
                this.positionDropdown();
            } else if (dropdown.matches(':popover-open')) {
                dropdown.hidePopover();
            }
        },

        /** Places the popover under its trigger, or above it when there is more room there. */
        positionDropdown() {
            const dropdown = this.$refs?.dropdown;
            const trigger = this.$refs?.trigger;
            if (!this.open || !dropdown?.hasAttribute?.('popover') || !trigger) return;
            const rect = trigger.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom - 8;
            const above = rect.top - 8;
            const height = Math.min(320, Math.max(below, above));
            dropdown.style.width = `${rect.width}px`;
            dropdown.style.maxHeight = `${Math.max(0, height)}px`;
            dropdown.style.left = `${Math.max(0, Math.min(rect.left, window.innerWidth - rect.width))}px`;
            dropdown.style.top = `${below >= Math.min(320, above) ? rect.bottom + 4 : Math.max(4, rect.top - dropdown.offsetHeight - 4)}px`;
        },

        get hasValue() {
            return this.multiple ? this.selected.length > 0 : this.selected !== null;
        },

        get selectedLabel() {
            if (this.multiple || this.selected === null) return '';
            return this._labels[this.selected] ?? this.selected;
        },

        get selectedChips() {
            return this.multiple ? this.selected.map((id) => ({ id, text: this._labels[id] ?? id })) : [];
        },

        isSelected(id) {
            const key = normalise(id);
            return this.multiple ? this.selected.includes(key) : this.selected === key;
        },

        optionId(idx) {
            return `${this.$id ? this.$id('arch-lookup-option') : 'arch-lookup-option'}-${idx}`;
        },

        openDropdown() {
            if (this.open) return;
            this.open = true;
            this.activeIdx = -1;
            this._fetchOptions(this.query);
            this._focusSearch();
        },

        /** Focuses the search box once x-show has displayed it (a hidden input cannot take focus). */
        _focusSearch(attempt = 0) {
            const search = this.$refs?.search;
            if (!search || !this.open) return;
            if (search.getClientRects?.().length > 0) {
                search.focus();
            } else if (attempt < 20) {
                setTimeout(() => this._focusSearch(attempt + 1), 16);
            }
        },

        closeDropdown() {
            this.open = false;
            this.activeIdx = -1;
        },

        toggleDropdown() {
            if (this.open) this.closeDropdown();
            else this.openDropdown();
        },

        onQueryInput() {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => this._fetchOptions(this.query), 250);
        },

        _endpoint(params) {
            if (!this._url) return null;
            const query = new URLSearchParams(params).toString();
            return this._url + (this._url.includes('?') ? '&' : '?') + query;
        },

        async _fetchOptions(term = '') {
            const endpoint = this._endpoint({ q: term ?? '' });
            if (!endpoint) return;
            const request = ++this._request;
            this.loading = true;
            try {
                const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = response.ok ? await response.json() : [];
                if (request !== this._request) return;
                this.options = (Array.isArray(data) ? data : (data.results ?? [])).map((option) => ({ ...option, id: String(option.id) }));
                this.options.forEach((option) => { this._labels[option.id] = option.text; });
                this.activeIdx = this.options.length > 0 ? Math.min(Math.max(this.activeIdx, -1), this.options.length - 1) : -1;
            } catch {
                if (request === this._request) this.options = [];
            } finally {
                if (request === this._request) this.loading = false;
            }
        },

        /** Fetches the labels of chosen ids the browser has not seen yet (a value the server set). */
        async _resolveLabels() {
            const missing = (this.multiple ? this.selected : [this.selected]).filter((id) => id !== null && !(id in this._labels));
            if (missing.length === 0) return;
            const endpoint = this._endpoint(missing.length === 1 ? { id: missing[0] } : missing.map((id) => ['ids[]', id]));
            if (!endpoint) return;
            try {
                const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const data = response.ok ? await response.json() : [];
                (Array.isArray(data) ? data : []).forEach((option) => { this._labels[String(option.id)] = option.text; });
            } catch {
                // The id is shown until a label arrives.
            }
        },

        /** Takes a value the server holds, without reporting it back as a change. */
        syncValue(next) {
            if (this.multiple) {
                const list = normaliseList(next);
                if (list.join('\u0000') !== this.selected.join('\u0000')) this.selected = list;
            } else {
                const id = normalise(typeof next === 'object' && next !== null ? (next.val ?? next.id) : next);
                if (typeof next === 'object' && next !== null && next.txt && id !== null) this._labels[id] = next.txt;
                if (id !== this.selected) this.selected = id;
            }
            this._resolveLabels();
        },

        select(id, text) {
            const key = normalise(id);
            if (key === null) {
                this.clear();
                this.closeDropdown();
                return;
            }
            if (text !== undefined && text !== null) this._labels[key] = text;

            if (this.multiple) {
                this.selected = this.selected.includes(key)
                    ? this.selected.filter((item) => item !== key)
                    : [...this.selected, key];
            } else {
                this.selected = key;
                this.closeDropdown();
                this.$nextTick?.(() => this._focusTrigger());
            }
            this._changed();
        },

        removeChip(id) {
            const key = normalise(id);
            this.selected = this.selected.filter((item) => item !== key);
            this._changed();
        },

        clear() {
            this.selected = this.multiple ? [] : null;
            this._changed();
        },

        _changed() {
            if (typeof onChange === 'function') onChange.call(this, this.multiple ? [...this.selected] : this.selected);
        },

        _focusTrigger() {
            const root = this.$el?.closest?.('.arch-combobox') ?? this.$root;
            root?.querySelector?.('.arch-combobox-trigger, [role="combobox"]')?.focus?.();
        },

        _scrollActiveIntoView() {
            this.$nextTick?.(() => {
                this.$refs?.optionList?.querySelectorAll?.('[role="option"]')?.[this.activeIdx + this._leadingOptions()]
                    ?.scrollIntoView?.({ block: 'nearest' });
            });
        },

        /** Options rendered before the fetched ones (an "All" or "— Select —" row). */
        _leadingOptions() {
            const list = this.$refs?.optionList?.querySelectorAll?.('[role="option"]');
            return list ? Math.max(0, list.length - this.options.length) : 0;
        },

        onKeydown(event) {
            const last = this.options.length - 1;
            switch (event.key) {
                case 'ArrowDown':
                    event.preventDefault();
                    if (!this.open) { this.openDropdown(); return; }
                    this.activeIdx = this.activeIdx >= last ? 0 : this.activeIdx + 1;
                    this._scrollActiveIntoView();
                    return;
                case 'ArrowUp':
                    event.preventDefault();
                    if (!this.open) { this.openDropdown(); return; }
                    this.activeIdx = this.activeIdx <= 0 ? last : this.activeIdx - 1;
                    this._scrollActiveIntoView();
                    return;
                case 'Home':
                    if (!this.open || last < 0) return;
                    event.preventDefault();
                    this.activeIdx = 0;
                    this._scrollActiveIntoView();
                    return;
                case 'End':
                    if (!this.open || last < 0) return;
                    event.preventDefault();
                    this.activeIdx = last;
                    this._scrollActiveIntoView();
                    return;
                case 'Enter':
                    if (!this.open) return;
                    event.preventDefault();
                    if (this.activeIdx >= 0 && this.activeIdx <= last) {
                        const option = this.options[this.activeIdx];
                        this.select(option.id, option.text);
                    }
                    return;
                case 'Escape':
                    if (!this.open) return;
                    event.preventDefault();
                    event.stopPropagation();
                    this.closeDropdown();
                    this._focusTrigger();
                    return;
                case 'Tab':
                    this.closeDropdown();
                    return;
                case 'Backspace':
                    if (this.multiple && this.query === '' && this.selected.length > 0) {
                        this.removeChip(this.selected[this.selected.length - 1]);
                    }
                    return;
                default:
            }
        },
    };
}
