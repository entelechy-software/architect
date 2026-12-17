/**
 * architectForms — Alpine.js components backing the interactive Forms
 * field views added in Phase 4 (resources/views/forms/fields/*.blade.php).
 *
 * Each export is registered as an Alpine.data() factory and instantiated
 * via x-data="architectXyz({...})" in the matching Blade view.
 */
import Sortable from 'sortablejs';
import { architectKanbanMove } from './architectKanbanMove.js';
import { observeSortableMotion } from './sortableMotion.js';
import Tribute from 'tributejs';
import { CronExpressionParser } from 'cron-parser';
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import Image from '@tiptap/extension-image';
import { architectDateRange } from './dateRange.js';
import { architectNumericBounds } from './numericBounds.js';
import { architectLookupCombobox } from './architectLookupCombobox.js';

/** Replaces `:name` placeholders in a translated message. */
function architectFormatMessage(template, values = {}) {
    return String(template ?? '').replace(/:(\w+)/g, (match, name) => name in values ? String(values[name]) : match);
}

/**
 * Human-readable file size ("1.4 MB").
 *
 * @param {number} bytes
 * @returns {string}
 */
function architectFormatBytes(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return '';
    if (bytes < 1024) return `${bytes} B`;

    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes / 1024;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit += 1;
    }

    return `${value >= 10 || Number.isInteger(value) ? Math.round(value) : value.toFixed(1)} ${units[unit]}`;
}

/**
 * Client-side pre-check of one file against a FileUpload's accept list and size limit. The server
 * re-validates every upload; this only saves a round trip and explains the problem next to the file.
 *
 * @param {{name: string, size: number, type?: string}} file
 * @param {{accept?: string|null, maxSizeKb?: number|null}} limits
 * @returns {string|null} A message, or null when the file is acceptable.
 */
function architectFileUploadCheck(file, { accept = null, maxSizeKb = null, labels = {} } = {}) {
    if (maxSizeKb !== null && file.size > maxSizeKb * 1024) {
        return (labels.largerThan ?? 'Larger than the :size limit').replace(':size', architectFormatBytes(maxSizeKb * 1024));
    }

    const tokens = String(accept ?? '').split(',').map((t) => t.trim().toLowerCase()).filter(Boolean);
    if (tokens.length === 0) return null;

    const name = String(file.name ?? '').toLowerCase();
    const type = String(file.type ?? '').toLowerCase();
    const allowed = tokens.some((token) => {
        if (token.startsWith('.')) return name.endsWith(token);
        if (token.endsWith('/*')) return type.startsWith(token.slice(0, -1));
        if (token.includes('/')) return type === token;

        return name.endsWith(`.${token}`);
    });

    return allowed ? null : (labels.typeNotAccepted ?? 'This file type is not accepted');
}

/**
 * Splits dropped/selected files into those to upload and those rejected up front (wrong type, too
 * large, or beyond the file limit). A single-file field always takes only the first valid file and
 * replaces what was there.
 *
 * @param {Array<{name: string, size: number, type?: string}>} files
 * @param {{multiple: boolean, existing: number, maxFiles?: number|null, accept?: string|null, maxSizeKb?: number|null}} options
 * @returns {{accepted: Array, rejected: Array<{file: Object, error: string}>}}
 */
function architectFileUploadPlan(files, { multiple, existing = 0, maxFiles = null, accept = null, maxSizeKb = null, labels = {} }) {
    const accepted = [];
    const rejected = [];
    const room = multiple ? (maxFiles === null ? Infinity : Math.max(0, maxFiles - existing)) : 1;

    files.forEach((file) => {
        const problem = architectFileUploadCheck(file, { accept, maxSizeKb, labels });

        if (problem !== null) {
            rejected.push({ file, error: problem });
        } else if (accepted.length >= room) {
            const message = multiple
                ? (maxFiles === 1
                    ? (labels.onlyOneFileAllowed ?? 'Only one file allowed')
                    : (labels.onlyFilesAllowed ?? 'Only :count files allowed').replace(':count', maxFiles))
                : (labels.onlyOneFileAllowed ?? 'Only one file allowed');
            rejected.push({ file, error: message });
        } else {
            accepted.push(file);
        }
    });

    return { accepted, rejected };
}

/**
 * Backs FileUpload: click-to-browse, real drag and drop, a progress bar driven by Livewire's upload
 * events, and a list of the chosen files (name, size, image thumbnail, per-file error, remove button).
 * Files are sent with Livewire's own `$upload`/`$uploadMultiple`, so the property ends up holding the
 * same temporary uploads a `wire:model` file input would produce.
 *
 * @param {Object}      options
 * @param {string}      options.wireField
 * @param {boolean}     options.multiple
 * @param {string|null} options.accept
 * @param {number|null} options.maxSizeKb
 * @param {number|null} options.maxFiles
 * @param {Object}      options.labels  Translated messages.
 */
function architectFileUpload({ wireField, multiple = false, accept = null, maxSizeKb = null, maxFiles = null, labels = {} }) {
    labels = {
        fileUploaded: 'file uploaded',
        filesUploaded: 'files uploaded',
        uploadFailed: 'Upload failed',
        removed: 'removed',
        ...labels,
    };
    let sequence = 0;

    return {
        dragging: false,
        entries: [],
        progress: null,
        status: '',

        init() {
            // $el resolves to the element running the current handler, so keep the component root.
            this.rootEl = this.$el;
            const value = this.$wire.get(wireField);
            const list = Array.isArray(value) ? value : (value ? [value] : []);

            this.entries = list
                .filter((item) => typeof item === 'string')
                .map((item) => this.entryFor({ name: item.split('/').pop().replace(/^livewire-file:/, '') }, item.startsWith('livewire-file:') ? item.slice(14) : null));
        },

        entryFor(file, tmp = null, error = null) {
            sequence += 1;

            return {
                id: sequence,
                name: file.name,
                size: file.size ?? null,
                preview: file.type?.startsWith?.('image/') && typeof URL !== 'undefined' && URL.createObjectURL ? URL.createObjectURL(file) : null,
                tmp,
                error,
                uploading: false,
            };
        },

        get uploading() {
            return this.entries.some((e) => e.uploading);
        },

        get full() {
            return multiple && maxFiles !== null && this.entries.filter((e) => !e.error).length >= maxFiles;
        },

        sizeLabel(entry) {
            return entry.size === null ? '' : architectFormatBytes(entry.size);
        },

        browse() {
            this.$refs.input.click();
        },

        onChange(event) {
            this.add(Array.from(event.target.files ?? []));
            event.target.value = '';
        },

        onDrop(event) {
            this.dragging = false;
            this.add(Array.from(event.dataTransfer?.files ?? []));
        },

        onDragLeave(event) {
            if (!this.rootEl.contains(event.relatedTarget)) this.dragging = false;
        },

        add(files) {
            if (files.length === 0) return;

            const existing = this.entries.filter((e) => !e.error).length;
            const { accepted, rejected } = architectFileUploadPlan(files, { multiple, existing, maxFiles, accept, maxSizeKb, labels });

            // Earlier rejections are dismissed once the user tries again.
            this.entries = this.entries.filter((e) => !e.error);
            rejected.forEach(({ file, error }) => this.entries.push(this.entryFor(file, null, error)));

            if (accepted.length === 0) return;

            if (!multiple) this.discardAll();

            const batch = accepted.map((file) => {
                const entry = this.entryFor(file);
                entry.uploading = true;
                this.entries.push(entry);

                // Alpine wraps pushed objects in a reactive proxy; mutate that, not the raw object.
                return this.entries[this.entries.length - 1];
            });

            this.upload(accepted, batch);
        },

        upload(files, batch) {
            const finish = (result) => {
                const names = Array.isArray(result) ? result : [result];
                batch.forEach((entry, i) => {
                    entry.tmp = names[i] ?? null;
                    entry.uploading = false;
                });
                this.progress = null;
                this.status = `${batch.length} ${batch.length === 1 ? labels.fileUploaded : labels.filesUploaded}`;
            };
            const fail = () => {
                batch.forEach((entry) => {
                    entry.uploading = false;
                    entry.error = labels.uploadFailed;
                });
                this.progress = null;
            };
            const progress = (event) => {
                this.progress = event.detail?.progress ?? null;
            };

            if (multiple) {
                this.$wire.$uploadMultiple(wireField, files, finish, fail, progress);
            } else {
                this.$wire.$upload(wireField, files[0], finish, fail, progress);
            }
        },

        discardAll() {
            this.entries.slice().forEach((entry) => this.release(entry));
            this.entries = [];
        },

        release(entry) {
            if (entry.preview && typeof URL !== 'undefined' && URL.revokeObjectURL) URL.revokeObjectURL(entry.preview);
        },

        remove(entry) {
            this.release(entry);
            const rest = this.entries.filter((e) => e.id !== entry.id);

            if (entry.tmp && multiple) {
                this.$wire.$removeUpload(wireField, entry.tmp, () => {});
            } else if (!entry.error) {
                this.$wire.set(wireField, multiple ? rest.filter((e) => !e.error && e.tmp).map((e) => `livewire-file:${e.tmp}`) : null);
            }

            this.entries = rest;
            this.status = `${entry.name} ${labels.removed}`;
        },
    };
}

/**
 * Backs the character-count indicator under TextField/TextareaField when
 * showCharCount() is enabled. Computes either the live typed count
 * (countup) or the count remaining until maxLength (countdown), and
 * optionally substitutes the result into a custom message template via a
 * "#" placeholder.
 *
 * @param {Object}      options
 * @param {string}      options.name       Form field name (formData key).
 * @param {number}      options.maxLength
 * @param {string}      options.mode       'countup' | 'countdown'.
 * @param {string|null} options.message    Template containing "#", or null for the bare number.
 */
function architectCharCount({ name, maxLength, mode = 'countup', message = null }) {
    return {
        get display() {
            const length = this.$wire.formData[name]?.length ?? 0;
            const count = mode === 'countdown' ? maxLength - length : length;

            return message ? message.replace('#', count) : String(count);
        },
    };
}

/**
 * AJAX single/multi-select combobox backing LookupField.
 *
 * @param {Object}  options
 * @param {string}  options.url        Source endpoint — receives ?q= for search.
 * @param {boolean} options.multi      Whether multiple selections are allowed.
 * @param {string}  options.wireField  Livewire property path, e.g. "formData.member_id".
 */
function architectCombobox({ url, multi = false, wireField }) {
    return {
        open: false,
        query: '',
        options: [],
        loading: false,
        selected: multi ? [] : null,
        selectedLabel: '',
        _debounce: null,
        _positionDropdown: null,

        init() {
            this._positionDropdown = () => this.positionDropdown();
            window.addEventListener('resize', this._positionDropdown);
            window.addEventListener('scroll', this._positionDropdown, true);
        },

        destroy() {
            clearTimeout(this._debounce);
            window.removeEventListener('resize', this._positionDropdown);
            window.removeEventListener('scroll', this._positionDropdown, true);
        },

        syncDropdown() {
            const dropdown = this.$refs.dropdown;
            if (this.open) {
                if (!dropdown.matches(':popover-open')) dropdown.showPopover();
                this.positionDropdown();
            } else if (dropdown.matches(':popover-open')) {
                dropdown.hidePopover();
            }
        },

        positionDropdown() {
            if (!this.open) return;
            const trigger = this.$refs.trigger.getBoundingClientRect();
            const dropdown = this.$refs.dropdown;
            const below = window.innerHeight - trigger.bottom - 8;
            const above = trigger.top - 8;
            const height = Math.min(300, Math.max(below, above));
            dropdown.style.width = `${trigger.width}px`;
            dropdown.style.maxHeight = `${Math.max(0, height)}px`;
            dropdown.style.left = `${Math.max(0, Math.min(trigger.left, window.innerWidth - trigger.width))}px`;
            dropdown.style.top = `${below >= Math.min(300, above) ? trigger.bottom + 4 : Math.max(4, trigger.top - dropdown.offsetHeight - 4)}px`;
        },

        get hasValue() {
            return multi ? this.selected.length > 0 : this.selected !== null;
        },

        toggleDropdown() {
            this.open = !this.open;
            if (this.open) {
                this.search('');
                this.$nextTick(() => this.$refs.search?.focus());
            }
        },

        closeDropdown() {
            this.open = false;
        },

        onQueryInput() {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => this.search(this.query), 250);
        },

        async search(term) {
            if (!url) return;
            this.loading = true;
            try {
                const response = await fetch(`${url}?q=${encodeURIComponent(term)}`);
                const data = await response.json();
                this.options = Array.isArray(data) ? data : (data.results ?? []);
            } catch {
                this.options = [];
            } finally {
                this.loading = false;
            }
        },

        isSelected(id) {
            return multi ? this.selected.includes(id) : this.selected === id;
        },

        select(id, text) {
            if (id === null) {
                this.clear();
                return;
            }

            if (multi) {
                if (!this.selected.includes(id)) this.selected.push(id);
            } else {
                this.selected = id;
                this.selectedLabel = text;
                this.open = false;
            }

            this.$wire.set(wireField, multi ? this.selected : { val: id, txt: text });
        },

        clear() {
            this.selected = multi ? [] : null;
            this.selectedLabel = '';
            this.$wire.set(wireField, multi ? [] : null);
        },
    };
}

/**
 * Keeps fields declared with computedFrom() fresh: when any field they depend on changes in the browser,
 * asks the server to recompute (after a short pause so typing is not interrupted). The deferred values
 * travel with that request, and the recalculated values come back in its response.
 *
 * @param {Object}         options
 * @param {Array<string>}  options.dependencies  formData keys that computed fields read.
 * @param {number}         options.delay         Debounce in milliseconds.
 */
function architectComputed({ dependencies = [], delay = 300 } = {}) {
    return {
        timer: null,

        init() {
            dependencies.forEach((name) => {
                this.$wire.$watch(`formData.${name}`, () => this.schedule());
            });
        },

        schedule() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.$wire.$refresh(), delay);
        },

        destroy() {
            clearTimeout(this.timer);
        },
    };
}

/** Deep copy of plain data (rows of form values). */
function architectClone(value) {
    return value === undefined ? undefined : JSON.parse(JSON.stringify(value));
}

/**
 * Updates `target` in place so it holds the same data as `source`, touching only what differs. Keeps
 * object identity (and so focus, caret and reactivity) for everything that did not change.
 *
 * @param {Array|Object} target
 * @param {Array|Object} source
 */
function architectSyncInto(target, source) {
    const isContainer = (v) => v !== null && typeof v === 'object';
    const assign = (key, value) => {
        const current = target[key];

        if (isContainer(value) && isContainer(current) && Array.isArray(value) === Array.isArray(current)) {
            architectSyncInto(current, value);
        } else if (current !== value) {
            target[key] = isContainer(value) ? architectClone(value) : value;
        }
    };

    if (Array.isArray(target)) {
        source.forEach((value, index) => assign(index, value));
        if (target.length > source.length) target.splice(source.length);

        return;
    }

    Object.keys(source).forEach((key) => assign(key, source[key]));
    Object.keys(target).forEach((key) => {
        if (!(key in source)) delete target[key];
    });
}

/**
 * Returns a copy of `rows` with the row at `from` moved to `to`; out-of-range moves leave the list as it is.
 *
 * @param {Array}  rows
 * @param {number} from
 * @param {number} to
 * @returns {Array}
 */
function architectRepeaterMove(rows, from, to) {
    if (from === to || from < 0 || from >= rows.length || to < 0 || to >= rows.length) return rows;

    const next = [...rows];
    next.splice(to, 0, next.splice(from, 1)[0]);

    return next;
}

/**
 * Returns a copy of `rows` with a deep copy of the row at `index` inserted straight after it, or the same
 * list when the row does not exist or `maxItems` is already reached.
 *
 * @param {Array}       rows
 * @param {number}      index
 * @param {number|null} maxItems
 * @returns {Array}
 */
function architectRepeaterDuplicate(rows, index, maxItems = null) {
    if (index < 0 || index >= rows.length || (maxItems !== null && rows.length >= maxItems)) return rows;

    const next = [...rows];
    next.splice(index + 1, 0, JSON.parse(JSON.stringify(rows[index])));

    return next;
}

/**
 * Pads `rows` with fresh default rows up to `minItems`.
 *
 * @param {Array}       rows
 * @param {number|null} minItems
 * @param {Object}      rowDefaults
 * @returns {Array}
 */
function architectRepeaterFill(rows, minItems, rowDefaults) {
    if (minItems === null || rows.length >= minItems) return rows;

    const next = [...rows];
    while (next.length < minItems) next.push({ ...rowDefaults });

    return next;
}

/**
 * Builds a row heading from a template. `{n}` is the 1-based position; `{name}` is replaced by that
 * sub-field's value in the row (or nothing when it is empty).
 *
 * @param {string|null} template
 * @param {Object}      row
 * @param {number}      index
 * @returns {string}
 */
function architectRepeaterLabel(template, row, index) {
    if (!template) return '';

    return template
        .replace(/\{(\w+)\}/g, (_, key) => {
            if (key === 'n') return String(index + 1);
            const value = row?.[key];

            return value === null || value === undefined || typeof value === 'object' ? '' : String(value);
        })
        .replace(/\s+/g, ' ')
        .trim();
}

/**
 * The row actions Repeater and a nested Repeater share. The host component supplies `items` (current rows)
 * and `setItems(rows)` (replace them).
 *
 * @param {Object} options
 * @param {number|null} options.minItems
 * @param {number|null} options.maxItems
 * @param {Object}      options.rowDefaults
 * @param {string|null} options.itemLabel
 * @param {boolean}     options.reorderable
 * @param {boolean}     options.duplicable
 */
function architectRepeaterActions({ minItems = null, maxItems = null, rowDefaults = {}, itemLabel = null, reorderable = true, duplicable = true }) {
    return {
        reorderable,
        duplicable,

        canAdd() {
            return maxItems === null || this.items.length < maxItems;
        },

        canRemove() {
            return minItems === null || this.items.length > minItems;
        },

        canMove(index, delta) {
            const target = index + delta;

            return reorderable && target >= 0 && target < this.items.length;
        },

        canDuplicate() {
            return duplicable && this.canAdd();
        },

        rowLabel(row, index) {
            return architectRepeaterLabel(itemLabel, row, index);
        },

        seed() {
            this.setItems(architectRepeaterFill(this.items, minItems, rowDefaults));
        },

        add(row = {}) {
            if (!this.canAdd()) return;
            // A row must never be empty: Livewire round-trips an empty object as an empty array, and
            // values typed into an array's properties are then lost.
            this.setItems([...this.items, { ...rowDefaults, ...row }]);
        },

        remove(index) {
            if (!this.canRemove()) return;
            this.setItems(this.items.filter((_, i) => i !== index));
        },

        move(index, delta) {
            if (!this.canMove(index, delta)) return;
            this.setItems(architectRepeaterMove(this.items, index, index + delta));
            this.focusRow(index + delta, delta < 0 ? 'up' : 'down');
        },

        duplicate(index) {
            if (!this.canDuplicate()) return;
            this.setItems(architectRepeaterDuplicate(this.items, index, maxItems));
        },

        // After a row moves, keep the keyboard on it: focus the same move button, or the other one at the ends.
        focusRow(index, action) {
            this.$nextTick(() => {
                const row = this.$root.querySelectorAll(':scope > .arch-repeater__row')[index];
                const buttons = row ? [action, action === 'up' ? 'down' : 'up'].map((a) => row.querySelector(`[data-action="${a}"]:not([disabled])`)) : [];
                buttons.find(Boolean)?.focus();
            });
        },

        // Alt+Up / Alt+Down moves the row that holds the focus.
        onRowKey(event, index) {
            // Keys pressed inside a nested repeater's row belong to that row, not to the one around it.
            if (event.target.closest?.('.arch-repeater__row') !== event.currentTarget) return;
            if (!event.altKey || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;

            event.preventDefault();
            this.move(index, event.key === 'ArrowUp' ? -1 : 1);
        },
    };
}

/**
 * Backs a Repeater nested inside another Repeater's row. It edits the array held by the parent row
 * (`row[key]`) in place, so the parent's own watcher keeps the whole tree synced to Livewire.
 *
 * @param {Object}      options
 * @param {Object}      options.row          The parent row's reactive object.
 * @param {string}      options.key          The sub-field name that holds this repeater's rows.
 * @param {number|null} options.minItems
 * @param {number|null} options.maxItems
 * @param {Object}      options.rowDefaults  Starting value for each sub-field of a new row.
 * @param {string|null} options.itemLabel
 * @param {boolean}     options.reorderable
 * @param {boolean}     options.duplicable
 */
function architectRowRepeater({ row, key, minItems = null, maxItems = null, rowDefaults = {}, itemLabel = null, reorderable = true, duplicable = true }) {
    return {
        ...architectRepeaterActions({ minItems, maxItems, rowDefaults, itemLabel, reorderable, duplicable }),

        init() {
            if (!Array.isArray(row[key])) row[key] = [];
            this.seed();
        },

        get items() {
            return Array.isArray(row[key]) ? row[key] : [];
        },

        // Edit the list in place: replacing the array leaves the form's synced copy pointing at the old one.
        setItems(rows) {
            if (Array.isArray(row[key])) row[key].splice(0, row[key].length, ...rows);
            else row[key] = rows;
        },
    };
}

/**
 * Backs Repeater and Builder — an ordered list of rows that can be added, removed, duplicated and
 * reordered. Row sub-fields are plain objects synced back to Livewire as a whole array.
 *
 * @param {Object}       options
 * @param {string}       options.wireField  Livewire property path.
 * @param {number|null}  options.minItems
 * @param {number|null}  options.maxItems
 * @param {Object}       options.rowDefaults  Starting value for each sub-field of a new row.
 * @param {string|null}  options.itemLabel
 * @param {boolean}      options.reorderable
 * @param {boolean}      options.duplicable
 */
function architectRepeater({ wireField, minItems = null, maxItems = null, rowDefaults = {}, itemLabel = null, reorderable = true, duplicable = true }) {
    return {
        ...architectRepeaterActions({ minItems, maxItems, rowDefaults, itemLabel, reorderable, duplicable }),

        items: [],

        init() {
            this.items = architectClone(this.$wire.get(wireField) ?? []);
            // Deferred (live = false): the rows travel with the next action. A request per keystroke lets a
            // slow response overwrite what was typed into another row in the meantime. The server gets a
            // copy, never the live array: Livewire keeps what it sent and compares the response with it,
            // so a shared array would make edits made while a request is in flight look like server changes.
            this.$watch('items', (value) => this.$wire.set(wireField, architectClone(value), false));
            // Values the server changed (a computed field inside a row) flow back into the rows.
            this.$wire.$watch(wireField, (value) => {
                if (JSON.stringify(value ?? []) !== JSON.stringify(this.items)) architectSyncInto(this.items, value ?? []);
            });
            this.seed();
        },

        // Edit the list in place: replacing the array leaves the form's synced copy pointing at the old one.
        setItems(rows) {
            this.items.splice(0, this.items.length, ...rows);
        },
    };
}

/**
 * Backs TagsInput — free-text tags with optional autocomplete suggestions.
 *
 * @param {Object}              options
 * @param {string}              options.wireField
 * @param {Array<string>}       options.suggestions
 * @param {boolean}             options.allowCreate
 */
function architectTagsInput({ wireField, suggestions = [], allowCreate = true }) {
    return {
        tags: [],
        query: '',
        suggestions,

        init() {
            this.tags = this.$wire.get(wireField) ?? [];
            this.$watch('tags', (value) => this.$wire.set(wireField, value));
        },

        addFromQuery() {
            const value = this.query.trim();
            if (value === '') return;
            if (!allowCreate && !this.suggestions.includes(value)) return;
            if (!this.tags.includes(value)) this.tags.push(value);
            this.query = '';
        },

        removeTag(index) {
            this.tags.splice(index, 1);
        },
    };
}

/**
 * Backs KeyValue — repeatable {key, value} rows.
 *
 * @param {Object} options
 * @param {string} options.wireField
 */
function architectKeyValue({ wireField }) {
    return {
        rows: [],

        init() {
            const initial = this.$wire.get(wireField) ?? {};
            this.rows = Object.entries(initial).map(([key, value]) => ({ key, value }));
            this.$watch('rows', (value) => {
                const obj = {};
                value.forEach(({ key, value: v }) => { if (key !== '') obj[key] = v; });
                this.$wire.set(wireField, obj);
            });
        },

        add() {
            this.rows.push({ key: '', value: '' });
        },

        remove(index) {
            this.rows.splice(index, 1);
        },
    };
}

/**
 * Converts the native colour input's #rrggbb value into the field's configured notation.
 *
 * @param {string} hex
 * @param {'hex'|'rgb'|'hsl'} format
 * @returns {string}
 */
function architectColorFromHex(hex, format) {
    const match = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex);
    if (!match || format === 'hex') return hex;
    const [r, g, b] = match.slice(1).map((part) => parseInt(part, 16));
    if (format === 'rgb') return `rgb(${r}, ${g}, ${b})`;

    const [red, green, blue] = [r, g, b].map((channel) => channel / 255);
    const max = Math.max(red, green, blue);
    const min = Math.min(red, green, blue);
    const lightness = (max + min) / 2;
    const delta = max - min;
    let hue = 0;
    let saturation = 0;
    if (delta !== 0) {
        saturation = delta / (1 - Math.abs(2 * lightness - 1));
        hue = max === red ? ((green - blue) / delta) % 6 : max === green ? (blue - red) / delta + 2 : (red - green) / delta + 4;
        hue = Math.round(hue * 60);
        if (hue < 0) hue += 360;
    }

    return `hsl(${hue}, ${Math.round(saturation * 100)}%, ${Math.round(lightness * 100)}%)`;
}

/**
 * Backs ColorPicker — keeps a hex/rgb/hsl string in sync with Livewire.
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {string} options.format
 * @param {boolean} options.withAlpha
 */
function architectColorPicker({ wireField, format = 'hex', withAlpha = false }) {
    return {
        format,
        withAlpha,
        value: '',

        init() {
            this.value = this.$wire.get(wireField) ?? '';
            this.$watch('value', (v) => this.$wire.set(wireField, v));
        },

        pick(hex) {
            this.value = architectColorFromHex(hex, this.format);
        },

        openPicker() {
            const picker = this.$refs.native;
            if (typeof picker.showPicker === 'function') picker.showPicker();
            else picker.click();
        },
    };
}

/**
 * Backs text inputs with autocomplete options — free-text entry with filtered
 * suggestions. Unlike a constrained select, the
 * user isn't required to pick a suggestion; whatever they've typed commits
 * as-is, suggestions merely narrow/assist.
 *
 * @param {Object}                options
 * @param {string}                options.wireField
 * @param {Object<string,string>} options.options  key => label pairs.
 */
function architectAutocomplete({ wireField, options = {} }) {
    return {
        suggestions: [],
        activeIndex: -1,
        _debounce: null,

        init() {
            this.$refs.input.value = this.$wire.get(wireField) ?? '';
        },

        onInput(value) {
            this.activeIndex = -1;
            this.filter(value);
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => {
                this._debounce = null;
                this.$wire.set(wireField, value);
            }, 300);
        },

        filter(term) {
            const needle = term.trim().toLowerCase();
            this.suggestions = needle === ''
                ? []
                : Object.entries(options)
                    .filter(([, label]) => label.toLowerCase().includes(needle))
                    .slice(0, 8)
                    .map(([key, label]) => ({ key, label }));
            this.render();
        },

        move(delta) {
            if (this.suggestions.length === 0) return;
            this.activeIndex = this.activeIndex < 0
                ? (delta < 0 ? this.suggestions.length - 1 : 0)
                : (this.activeIndex + delta + this.suggestions.length) % this.suggestions.length;
            this.render();
        },

        chooseActive() {
            if (this.activeIndex >= 0 && this.suggestions[this.activeIndex]) {
                this.choose(this.suggestions[this.activeIndex]);
            }
        },

        flush() {
            if (this._debounce === null) return;
            clearTimeout(this._debounce);
            this._debounce = null;
            this.$wire.set(wireField, this.$refs.input.value, false);
        },

        onEnter(event) {
            if (this.activeIndex >= 0) {
                event.preventDefault();
                this.chooseActive();
            } else {
                this.flush();
            }
        },

        onBlur() {
            this.flush();
            this.close();
        },

        choose(suggestion) {
            this.$refs.input.value = suggestion.label;
            this.close();
            clearTimeout(this._debounce);
            this._debounce = null;
            this.$wire.set(wireField, suggestion.label);
        },

        close() {
            this.suggestions = [];
            this.activeIndex = -1;
            this.render();
        },

        render() {
            const container = this.$refs.suggestions;
            container.innerHTML = '';
            this.suggestions.forEach((suggestion, index) => {
                const item = document.createElement('div');
                item.id = `${container.id}-option-${index}`;
                item.className = 'arch-autocomplete__suggestion';
                item.dataset.active = String(index === this.activeIndex);
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(index === this.activeIndex));
                item.textContent = suggestion.label;
                item.addEventListener('pointerdown', (e) => {
                    e.preventDefault();
                    this.choose(suggestion);
                });
                item.addEventListener('click', () => this.choose(suggestion));
                container.appendChild(item);
            });
        },
    };
}

/**
 * Backs SearchWithFiltersField — a search input that turns `filter:value`
 * tokens into removable chips as you type (FORMS_FEATURE_PLAN.md Phase 3).
 * Value shape: { query: string, filters: Object<string,string> }.
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.availableFilters  recognised filter keys.
 */
function architectSearchWithFilters({ wireField, availableFilters = [] }) {
    return {
        filters: {},
        _debounce: null,

        init() {
            const value = this.$wire.get(wireField) ?? {};
            this.filters = { ...(value.filters ?? {}) };
            this.$refs.search.value = value.query ?? '';
            this.renderChips();
        },

        onInput(value) {
            // "filter:value " (trailing space) commits a recognised token as a chip.
            const match = value.match(/(\S+):(\S+)\s$/);
            if (match && availableFilters.includes(match[1])) {
                this.filters[match[1]] = match[2];
                const remaining = value.slice(0, match.index) + value.slice(match.index + match[0].length);
                this.$refs.search.value = remaining;
                this.renderChips();
                this.commit(remaining);
                return;
            }
            this.commit(value);
        },

        onBackspace() {
            if (this.$refs.search.value !== '') return;
            const keys = Object.keys(this.filters);
            if (keys.length === 0) return;
            this.removeFilter(keys[keys.length - 1]);
        },

        removeFilter(key) {
            delete this.filters[key];
            this.renderChips();
            this.commit(this.$refs.search.value);
        },

        commit(query) {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => {
                this.$wire.set(wireField, { query, filters: { ...this.filters } });
            }, 300);
        },

        renderChips() {
            const container = this.$refs.chips;
            container.innerHTML = '';
            Object.entries(this.filters).forEach(([key, value]) => {
                const chip = document.createElement('span');
                chip.className = 'arch-chip';
                chip.textContent = `${key}:${value}`;

                const remove = document.createElement('span');
                remove.className = 'arch-chip-remove';
                remove.textContent = '×';
                remove.addEventListener('click', () => this.removeFilter(key));

                chip.appendChild(remove);
                container.appendChild(chip);
            });
        },
    };
}

/**
 * Applies a key press to a timeline segment: arrows move it, Shift+arrows resize its end, Alt+arrows
 * resize its start, Delete/Backspace remove it. Returns {start, end}, 'remove', or null for keys that
 * should be ignored. Results are clamped to [0, totalDuration] and a segment never shrinks below `step`.
 *
 * @param {string} key
 * @param {{shiftKey?: boolean, altKey?: boolean}} modifiers
 * @param {{start: number, end: number}} segment
 * @param {number} totalDuration
 * @param {number} step
 * @returns {{start: number, end: number}|'remove'|null}
 */
function architectTimelineKey(key, modifiers, segment, totalDuration, step) {
    if (key === 'Delete' || key === 'Backspace') return 'remove';
    if (key !== 'ArrowLeft' && key !== 'ArrowRight') return null;

    const delta = key === 'ArrowLeft' ? -step : step;
    let { start, end } = segment;

    if (modifiers.altKey) {
        start = Math.max(0, Math.min(end - step, start + delta));
    } else if (modifiers.shiftKey) {
        end = Math.min(totalDuration, Math.max(start + step, end + delta));
    } else {
        const length = end - start;
        start = Math.max(0, Math.min(totalDuration - length, start + delta));
        end = start + length;
    }

    const round = (v) => Math.round(v * 1000) / 1000;

    return { start: round(start), end: round(end) };
}

/**
 * Backs TimelineEditorField — place/drag/resize labelled segments along a
 * horizontal axis (FORMS_FEATURE_PLAN.md Phase 3, Wave C). Builds the whole
 * track/segment/toolbar DOM by hand (matches architectImageComparisonSlider's
 * pointer-drag pattern) since the Blade view only provides an empty track ref.
 * Value shape: array<{label, start, end}> (seconds).
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {number} options.totalDuration  track length in seconds.
 */
function architectTimelineEditor({ wireField, totalDuration = 3600, labels = {} }) {
    return {
        segments: [],
        _debounce: null,
        _dragOffset: 0,

        init() {
            this.segments = this.$wire.get(wireField) ?? [];
            const addButton = document.createElement('button');
            addButton.type = 'button';
            addButton.className = 'arch-timeline-editor__add';
            addButton.textContent = labels.addSegment;
            addButton.addEventListener('click', () => this.addSegment());
            this.$refs.track.before(addButton);
            this.render();
        },

        addSegment() {
            const last = this.segments[this.segments.length - 1];
            const start = last ? Math.min(last.end, totalDuration) : 0;
            const end = Math.min(totalDuration, start + Math.max(1, totalDuration * 0.1));
            this.segments.push({ label: labels.newSegment, start, end });
            this.render();
            this.commit();
        },

        removeSegment(index) {
            this.segments.splice(index, 1);
            this.render();
            this.commit();
        },

        commit() {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => {
                this.$wire.set(wireField, this.segments.map((s) => ({ ...s })));
            }, 300);
        },

        pctToSeconds(pct) {
            return Math.min(totalDuration, Math.max(0, (pct / 100) * totalDuration));
        },

        startDrag(index, mode, track) {
            const segment = this.segments[index];

            const onMove = (e) => {
                const rect = track.getBoundingClientRect();
                const pct = ((e.clientX - rect.left) / rect.width) * 100;
                const seconds = this.pctToSeconds(pct);

                if (mode === 'move') {
                    const duration = segment.end - segment.start;
                    const newStart = Math.max(0, Math.min(totalDuration - duration, seconds - this._dragOffset));
                    segment.start = newStart;
                    segment.end = newStart + duration;
                } else if (mode === 'resize-start') {
                    segment.start = Math.max(0, Math.min(segment.end - 1, seconds));
                } else {
                    segment.end = Math.min(totalDuration, Math.max(segment.start + 1, seconds));
                }

                this.render();
            };

            const onUp = () => {
                document.removeEventListener('pointermove', onMove);
                document.removeEventListener('pointerup', onUp);
                this.commit();
            };

            document.addEventListener('pointermove', onMove);
            document.addEventListener('pointerup', onUp);
        },

        render() {
            const track = this.$refs.track;
            track.innerHTML = '';

            this.segments.forEach((segment, index) => {
                const el = document.createElement('div');
                el.className = 'arch-timeline-editor__segment';
                el.style.left = `${(segment.start / totalDuration) * 100}%`;
                el.style.width = `${((segment.end - segment.start) / totalDuration) * 100}%`;
                el.tabIndex = 0;
                el.setAttribute('role', 'group');
                el.setAttribute('aria-label', architectFormatMessage(labels.segmentLabel, {
                    label: segment.label,
                    start: Math.round(segment.start),
                    end: Math.round(segment.end),
                }));
                el.setAttribute('aria-description', labels.instructions);
                el.addEventListener('keydown', (e) => {
                    if (e.target !== el) return; // typing in the label must not move the segment

                    const result = architectTimelineKey(e.key, e, segment, totalDuration, Math.max(1, totalDuration / 100));
                    if (result === null) return;

                    e.preventDefault();
                    if (result === 'remove') {
                        this._focusIndex = Math.min(index, this.segments.length - 2);
                        this.removeSegment(index);

                        return;
                    }

                    segment.start = result.start;
                    segment.end = result.end;
                    this._focusIndex = index;
                    this.render();
                    this.commit();
                });
                el.addEventListener('pointerdown', (e) => {
                    const rect = track.getBoundingClientRect();
                    const pct = ((e.clientX - rect.left) / rect.width) * 100;
                    this._dragOffset = this.pctToSeconds(pct) - segment.start;
                    this.startDrag(index, 'move', track);
                });

                const startHandle = document.createElement('span');
                startHandle.className = 'arch-timeline-editor__handle arch-timeline-editor__handle--start';
                startHandle.addEventListener('pointerdown', (e) => {
                    e.stopPropagation();
                    this.startDrag(index, 'resize-start', track);
                });

                const label = document.createElement('span');
                label.className = 'arch-timeline-editor__label';
                label.contentEditable = 'true';
                label.setAttribute('role', 'textbox');
                label.setAttribute('aria-label', labels.label);
                label.textContent = segment.label;
                label.addEventListener('pointerdown', (e) => e.stopPropagation());
                label.addEventListener('blur', () => {
                    segment.label = label.textContent.trim() || segment.label;
                    this.commit();
                });

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'arch-timeline-editor__remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', architectFormatMessage(labels.removeSegment, { label: segment.label }));
                remove.addEventListener('pointerdown', (e) => e.stopPropagation());
                remove.addEventListener('click', () => this.removeSegment(index));

                const endHandle = document.createElement('span');
                endHandle.className = 'arch-timeline-editor__handle arch-timeline-editor__handle--end';
                endHandle.addEventListener('pointerdown', (e) => {
                    e.stopPropagation();
                    this.startDrag(index, 'resize-end', track);
                });

                startHandle.setAttribute('aria-hidden', 'true');
                endHandle.setAttribute('aria-hidden', 'true');
                el.append(startHandle, label, remove, endHandle);
                track.appendChild(el);
            });

            if (this._focusIndex !== null && this._focusIndex !== undefined) {
                track.children[this._focusIndex]?.focus();
                this._focusIndex = null;
            }
        },
    };
}

/**
 * Toolbar button definitions backing architectRichEditor, keyed by the
 * strings accepted by RichEditor::toolbar(). `heading`/`bold`/etc. all
 * ship in TipTap's StarterKit; `link`/`image` are separate extensions,
 * included unconditionally below since both are statically bundled anyway.
 */
const RICH_EDITOR_TOOLS = {
    heading: { label: 'H2', run: (chain) => chain.toggleHeading({ level: 2 }).run(), isActive: (editor) => editor.isActive('heading', { level: 2 }) },
    bold: { run: (chain) => chain.toggleBold().run(), isActive: (editor) => editor.isActive('bold') },
    italic: { run: (chain) => chain.toggleItalic().run(), isActive: (editor) => editor.isActive('italic') },
    bulletList: { run: (chain) => chain.toggleBulletList().run(), isActive: (editor) => editor.isActive('bulletList') },
    orderedList: { run: (chain) => chain.toggleOrderedList().run(), isActive: (editor) => editor.isActive('orderedList') },
    blockquote: { run: (chain) => chain.toggleBlockquote().run(), isActive: (editor) => editor.isActive('blockquote') },
    codeBlock: { run: (chain) => chain.toggleCodeBlock().run(), isActive: (editor) => editor.isActive('codeBlock') },
    link: {
        run: (chain, labels) => {
            const url = window.prompt(labels.urlPrompt);
            return url ? chain.extendMarkRange('link').setLink({ href: url }).run() : chain.unsetLink().run();
        },
        isActive: (editor) => editor.isActive('link'),
    },
    image: {
        run: (chain, labels) => {
            const url = window.prompt(labels.imageUrlPrompt);
            return url ? chain.setImage({ src: url }).run() : false;
        },
        isActive: () => false,
    },
};

/**
 * Backs RichEditor — TipTap is a bundled dependency (see package.json),
 * not a CDN load, so it's ready synchronously. Keeps its HTML content
 * synced into the bound Livewire property; wire:ignore on the root
 * element (see rich-editor.blade.php) prevents Livewire from touching
 * the DOM TipTap manages. Also renders the toolbar buttons into
 * x-ref="toolbar" (previously left empty — RICH_EDITOR_TOOLS above is
 * what actually builds them) and keeps their active state in sync with
 * the editor's current selection.
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {Array<string>} options.toolbar
 */
function architectRichEditor({ wireField, controlId = '', label = '', toolbar = [], labels = {} }) {
    let editor = null;

    return {
        toolbar,

        init() {
            if (this.$el._architectRichEditor) {
                editor = this.$el._architectRichEditor;
                return;
            }

            const value = this.$wire.get(wireField) ?? '';

            editor = new Editor({
                element: this.$refs.editor,
                extensions: [StarterKit, Link, Image],
                content: value,
                editorProps: { attributes: { 'aria-label': label, id: controlId } },
                onUpdate: ({ editor }) => this.$wire.set(wireField, editor.getHTML()),
                onTransaction: () => this.refreshToolbarState(),
                onSelectionUpdate: () => this.refreshToolbarState(),
            });

            this.$el._architectRichEditor = editor;
            this.renderToolbar();
        },

        destroy() {
            if (this.$el._architectRichEditor !== editor) return;

            editor.destroy();
            delete this.$el._architectRichEditor;
            editor = null;
        },

        renderToolbar() {
            const container = this.$refs.toolbar;
            container.innerHTML = '';

            this.toolbar.forEach((tool) => {
                const definition = RICH_EDITOR_TOOLS[tool];
                if (!definition) return;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'arch-rich-editor__tool';
                button.dataset.tool = tool;
                button.textContent = labels[tool] ?? definition.label ?? '';
                button.addEventListener('mousedown', (event) => event.preventDefault());
                button.addEventListener('click', () => definition.run(editor.chain().focus(), labels));
                container.appendChild(button);
            });

            this.refreshToolbarState();
        },

        refreshToolbarState() {
            if (!editor) return;
            this.$refs.toolbar.querySelectorAll('[data-tool]').forEach((button) => {
                const definition = RICH_EDITOR_TOOLS[button.dataset.tool];
                button.dataset.active = String(definition ? definition.isActive(editor) : false);
            });
        },
    };
}

/**
 * Geometry of an image shown "cover"-style inside a crop frame at a zoom level (1 = just covers the
 * frame). Offsets are the image's top-left corner relative to the frame's top-left corner.
 *
 * @param {{imgW: number, imgH: number, frameW: number, frameH: number, zoom?: number}} input
 * @returns {{scale: number, dispW: number, dispH: number, minX: number, minY: number}}
 */
function architectCropGeometry({ imgW, imgH, frameW, frameH, zoom = 1 }) {
    const scale = Math.max(frameW / imgW, frameH / imgH) * Math.max(1, zoom);
    const dispW = imgW * scale;
    const dispH = imgH * scale;

    return { scale, dispW, dispH, minX: frameW - dispW, minY: frameH - dispH };
}

/**
 * Keeps the image covering the frame: the offset can never leave a gap on any side.
 *
 * @param {{x: number, y: number}} offset
 * @param {{minX: number, minY: number}} geometry
 * @returns {{x: number, y: number}}
 */
function architectCropClamp(offset, geometry) {
    return {
        x: Math.min(0, Math.max(geometry.minX, offset.x)),
        y: Math.min(0, Math.max(geometry.minY, offset.y)),
    };
}

/**
 * The region of the original image (in its own pixels) that is currently inside the frame.
 *
 * @param {{x: number, y: number}} offset
 * @param {{scale: number}} geometry
 * @param {number} frameW
 * @param {number} frameH
 * @returns {{sx: number, sy: number, sw: number, sh: number}}
 */
function architectCropSource(offset, geometry, frameW, frameH) {
    return {
        sx: 0 - offset.x / geometry.scale,
        sy: 0 - offset.y / geometry.scale,
        sw: frameW / geometry.scale,
        sh: frameH / geometry.scale,
    };
}

/**
 * Re-centres the offset after a zoom change so the point in the middle of the frame stays put.
 *
 * @param {{x: number, y: number}} offset
 * @param {{scale: number}} before
 * @param {{scale: number}} after
 * @param {number} frameW
 * @param {number} frameH
 * @returns {{x: number, y: number}}
 */
function architectCropRezoom(offset, before, after, frameW, frameH) {
    const cx = (frameW / 2 - offset.x) / before.scale;
    const cy = (frameH / 2 - offset.y) / before.scale;

    return { x: frameW / 2 - cx * after.scale, y: frameH / 2 - cy * after.scale };
}

/**
 * Size to capture a camera frame at: the source size, scaled down so its longest edge fits `maxWidth`.
 *
 * @param {number} width
 * @param {number} height
 * @param {number} maxWidth
 * @returns {{width: number, height: number}}
 */
function architectCaptureSize(width, height, maxWidth) {
    const longest = Math.max(width, height);
    if (longest <= maxWidth) return { width, height };

    const factor = maxWidth / longest;

    return { width: Math.round(width * factor), height: Math.round(height * factor) };
}

/**
 * Wraps a canvas blob as a File with an extension matching its type, ready for Livewire's upload.
 *
 * @param {Blob} blob
 * @param {string} basename
 * @returns {File}
 */
function architectBlobToFile(blob, basename) {
    const extension = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }[blob.type] ?? 'bin';

    return new File([blob], `${basename}.${extension}`, { type: blob.type });
}

/**
 * Backs ImageCropField: choose an image, pan (drag or arrow keys) and zoom it inside a fixed-ratio frame,
 * then upload only the cropped result, rendered on a canvas at the configured output size.
 *
 * @param {Object}  options
 * @param {string}  options.wireField
 * @param {number}  options.ratio        Frame width / height.
 * @param {number}  options.outputWidth
 * @param {string}  options.mime         Output MIME type.
 * @param {number}  options.quality
 * @param {string|null} options.accept
 * @param {number|null} options.maxSizeKb  Limit for the *chosen* image (the crop is much smaller).
 * @param {Object}  options.labels
 */
function architectImageCrop({ wireField, ratio = 1, outputWidth = 512, mime = 'image/jpeg', quality = 0.9, accept = null, maxSizeKb = null, labels = {} }) {
    const FRAME_WIDTH = 320;

    return {
        source: null,
        sourceUrl: null,
        zoom: 1,
        offset: { x: 0, y: 0 },
        frameW: FRAME_WIDTH,
        frameH: Math.round(FRAME_WIDTH / ratio),
        resultUrl: null,
        resultName: '',
        progress: null,
        error: '',
        busy: false,
        status: '',

        get geometry() {
            return this.source
                ? architectCropGeometry({ imgW: this.source.naturalWidth, imgH: this.source.naturalHeight, frameW: this.frameW, frameH: this.frameH, zoom: this.zoom })
                : null;
        },

        get imageStyle() {
            const g = this.geometry;

            return g ? `position:absolute;left:0;top:0;max-width:none;user-select:none;pointer-events:none;width:${g.dispW}px;height:${g.dispH}px;transform:translate(${this.offset.x}px,${this.offset.y}px)` : '';
        },

        browse() {
            this.$refs.input.click();
        },

        onChoose(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (file) this.load(file);
        },

        load(file) {
            this.error = architectFileUploadCheck(file, { accept, maxSizeKb, labels }) ?? '';
            if (this.error) return;

            const url = URL.createObjectURL(file);
            const image = document.createElement('img');
            image.onload = () => {
                this.releaseSource();
                this.source = image;
                this.sourceUrl = url;
                this.zoom = 1;
                const g = this.geometry;
                this.offset = architectCropClamp({ x: g.minX / 2, y: g.minY / 2 }, g);
                this.status = labels.ready;
            };
            image.onerror = () => {
                URL.revokeObjectURL(url);
                this.error = labels.unreadable;
            };
            image.src = url;
        },

        releaseSource() {
            if (this.sourceUrl) URL.revokeObjectURL(this.sourceUrl);
            this.source = null;
            this.sourceUrl = null;
        },

        setZoom(value) {
            const before = this.geometry;
            this.zoom = Math.max(1, Math.min(4, Number(value)));
            const after = this.geometry;
            this.offset = architectCropClamp(architectCropRezoom(this.offset, before, after, this.frameW, this.frameH), after);
        },

        moveBy(dx, dy) {
            this.offset = architectCropClamp({ x: this.offset.x + dx, y: this.offset.y + dy }, this.geometry);
        },

        onKey(event) {
            const step = event.shiftKey ? 40 : 10;
            const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };

            if (moves[event.key]) {
                event.preventDefault();
                this.moveBy(...moves[event.key]);
            } else if (event.key === '+' || event.key === '=') {
                event.preventDefault();
                this.setZoom(this.zoom + 0.1);
            } else if (event.key === '-') {
                event.preventDefault();
                this.setZoom(this.zoom - 0.1);
            }
        },

        startDrag(event) {
            if (!this.source) return;

            const start = { x: event.clientX, y: event.clientY, offset: { ...this.offset } };
            const frame = event.currentTarget;
            frame.setPointerCapture?.(event.pointerId);

            const move = (e) => {
                this.offset = architectCropClamp({ x: start.offset.x + e.clientX - start.x, y: start.offset.y + e.clientY - start.y }, this.geometry);
            };
            const up = () => {
                frame.removeEventListener('pointermove', move);
                frame.removeEventListener('pointerup', up);
            };

            frame.addEventListener('pointermove', move);
            frame.addEventListener('pointerup', up);
        },

        cancel() {
            this.releaseSource();
        },

        crop() {
            if (!this.source || this.busy) return;

            const g = this.geometry;
            const { sx, sy, sw, sh } = architectCropSource(this.offset, g, this.frameW, this.frameH);
            const canvas = document.createElement('canvas');
            canvas.width = outputWidth;
            canvas.height = Math.max(1, Math.round(outputWidth / ratio));
            canvas.getContext('2d').drawImage(this.source, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);

            canvas.toBlob((blob) => {
                if (!blob) {
                    this.error = labels.failed;
                    return;
                }
                this.send(architectBlobToFile(blob, 'cropped'));
            }, mime, quality);
        },

        send(file) {
            this.busy = true;
            this.error = '';
            if (this.resultUrl) URL.revokeObjectURL(this.resultUrl);
            const preview = URL.createObjectURL(file);

            this.$wire.$upload(
                wireField,
                file,
                () => {
                    this.busy = false;
                    this.progress = null;
                    this.resultUrl = preview;
                    this.resultName = file.name;
                    this.releaseSource();
                    this.status = labels.uploaded;
                },
                () => {
                    this.busy = false;
                    this.progress = null;
                    URL.revokeObjectURL(preview);
                    this.error = labels.uploadFailed;
                },
                (event) => { this.progress = event.detail?.progress ?? null; },
            );
        },

        remove() {
            if (this.resultUrl) URL.revokeObjectURL(this.resultUrl);
            this.resultUrl = null;
            this.resultName = '';
            this.$wire.set(wireField, null);
            this.status = labels.removed;
        },

        destroy() {
            this.releaseSource();
            if (this.resultUrl) URL.revokeObjectURL(this.resultUrl);
        },
    };
}

/**
 * Backs CameraCaptureField: opens the camera with getUserMedia, shows a live preview, captures a frame to
 * a canvas and uploads it. The stream is always stopped after a capture, on Stop, and when the component
 * is removed.
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {string} options.facingMode  'user' | 'environment'
 * @param {number} options.maxWidth
 * @param {string} options.mime
 * @param {number} options.quality
 * @param {Object} options.labels
 */
function architectCameraCapture({ wireField, facingMode = 'user', maxWidth = 1280, mime = 'image/jpeg', quality = 0.9, labels = {} }) {
    return {
        stream: null,
        active: false,
        resultUrl: null,
        error: '',
        busy: false,
        progress: null,
        status: '',

        async start() {
            this.error = '';

            if (!navigator.mediaDevices?.getUserMedia) {
                this.error = labels.unsupported;
                return;
            }

            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode }, audio: false });
            } catch (e) {
                this.error = e?.name === 'NotAllowedError'
                    ? labels.denied
                    : labels.noCamera;
                return;
            }

            this.active = true;
            await this.$nextTick();
            this.$refs.video.srcObject = this.stream;
            await this.$refs.video.play?.();
            this.status = labels.live;
        },

        stop() {
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            this.active = false;
            if (this.$refs.video) this.$refs.video.srcObject = null;
        },

        capture() {
            const video = this.$refs.video;
            if (!this.active || !video?.videoWidth) return;

            const { width, height } = architectCaptureSize(video.videoWidth, video.videoHeight, maxWidth);
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(video, 0, 0, width, height);

            canvas.toBlob((blob) => {
                if (!blob) {
                    this.error = labels.failed;
                    return;
                }
                this.stop();
                this.send(architectBlobToFile(blob, 'photo'));
            }, mime, quality);
        },

        send(file) {
            this.busy = true;
            if (this.resultUrl) URL.revokeObjectURL(this.resultUrl);
            const preview = URL.createObjectURL(file);

            this.$wire.$upload(
                wireField,
                file,
                () => {
                    this.busy = false;
                    this.progress = null;
                    this.resultUrl = preview;
                    this.status = labels.uploaded;
                },
                () => {
                    this.busy = false;
                    this.progress = null;
                    URL.revokeObjectURL(preview);
                    this.error = labels.uploadFailed;
                },
                (event) => { this.progress = event.detail?.progress ?? null; },
            );
        },

        retake() {
            this.remove();
            this.start();
        },

        remove() {
            if (this.resultUrl) URL.revokeObjectURL(this.resultUrl);
            this.resultUrl = null;
            this.$wire.set(wireField, null);
            this.status = labels.removed;
        },

        destroy() {
            this.stop();
            if (this.resultUrl) URL.revokeObjectURL(this.resultUrl);
        },
    };
}

/**
 * Applies typed or pasted text to the digit boxes of a segmented OTP field. Non-digits are ignored;
 * several digits (a paste or an SMS autofill) spread across the following boxes. An empty string
 * clears the box. Returns the new digits and the box that should take focus next.
 *
 * @param {Array<string>} digits
 * @param {number}        index
 * @param {string}        text
 * @returns {{digits: Array<string>, focus: number}}
 */
function architectOtpApply(digits, index, text) {
    const length = digits.length;
    const next = [...digits];
    const chars = String(text ?? '').replace(/\D/g, '').split('').filter(Boolean);

    if (chars.length === 0) {
        next[index] = '';

        return { digits: next, focus: index };
    }

    chars.slice(0, length - index).forEach((char, offset) => {
        next[index + offset] = char;
    });

    return { digits: next, focus: Math.min(index + chars.length, length - 1) };
}

/**
 * Where a key press on an OTP box should move focus: Backspace in an empty box clears and steps back,
 * arrows move one box, Home/End jump to the ends. Null for keys the box handles itself.
 *
 * @param {string}        key
 * @param {number}        index
 * @param {Array<string>} digits
 * @returns {{focus: number, clearPrevious?: boolean}|null}
 */
function architectOtpKey(key, index, digits) {
    const last = digits.length - 1;

    switch (key) {
        case 'Backspace':
            return digits[index] === '' && index > 0 ? { focus: index - 1, clearPrevious: true } : null;
        case 'ArrowLeft':
            return { focus: Math.max(0, index - 1) };
        case 'ArrowRight':
            return { focus: Math.min(last, index + 1) };
        case 'Home':
            return { focus: 0 };
        case 'End':
            return { focus: last };
        default:
            return null;
    }
}

/**
 * Backs OtpField::segmented() — one box per digit with auto-advance, backspace, arrow keys, paste and
 * optional submit once complete. Events are delegated from the group element.
 *
 * @param {Object}  options
 * @param {string}  options.wireField
 * @param {number}  options.length
 * @param {boolean} options.submitOnComplete
 */
function architectOtp({ wireField, length = 6, submitOnComplete = false }) {
    return {
        digits: Array.from({ length }, () => ''),

        init() {
            // $el resolves to the element running the current handler, so keep the group element.
            this.groupEl = this.$el;
            const stored = String(this.$wire.get(wireField) ?? '').replace(/\D/g, '');
            this.digits = Array.from({ length }, (_, i) => stored[i] ?? '');
            this.paint();
        },

        boxes() {
            return Array.from(this.groupEl.querySelectorAll('[data-otp-index]'));
        },

        indexOf(event) {
            const index = Number(event.target?.dataset?.otpIndex);

            return Number.isInteger(index) ? index : null;
        },

        paint() {
            this.boxes().forEach((box, i) => { box.value = this.digits[i]; });
        },

        commit() {
            const value = this.digits.join('');
            this.$wire.set(wireField, value);

            if (submitOnComplete && value.length === length) {
                this.$wire.submit();
            }
        },

        apply(index, text) {
            const result = architectOtpApply(this.digits, index, text);
            this.digits = result.digits;
            this.paint();
            this.boxes()[result.focus]?.focus();
            this.commit();
        },

        onInput(event) {
            const index = this.indexOf(event);
            if (index === null) return;

            this.apply(index, event.target.value);
        },

        onPaste(event) {
            const index = this.indexOf(event);
            if (index === null) return;

            event.preventDefault();
            this.apply(index, event.clipboardData?.getData('text') ?? '');
        },

        onKey(event) {
            const index = this.indexOf(event);
            if (index === null) return;

            const move = architectOtpKey(event.key, index, this.digits);
            if (move === null) return;

            event.preventDefault();

            if (move.clearPrevious) {
                this.digits[move.focus] = '';
                this.paint();
                this.commit();
            }

            this.boxes()[move.focus]?.focus();
        },
    };
}

/**
 * Which of the configured password requirements a value satisfies.
 *
 * @param {string} value
 * @param {number} minLength
 * @param {Array<{key: string, label: string}>} requirements
 * @returns {Array<{key: string, label: string, met: boolean}>}
 */
function architectPasswordChecks(value, minLength, requirements) {
    const v = value ?? '';
    const tests = {
        length: v.length >= minLength,
        mixedCase: /[a-z]/.test(v) && /[A-Z]/.test(v),
        numbers: /\d/.test(v),
        symbols: /[^A-Za-z0-9]/.test(v),
    };

    return requirements.map((r) => ({ ...r, met: tests[r.key] === true }));
}

/**
 * Backs PasswordStrengthField — live client-side strength scoring (length
 * + character-class variety, no third-party lib per
 * ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 1's dependency policy). The
 * score/meter are purely a UX aid; the real enforcement is server-side
 * (see PasswordStrengthField::getRules()).
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {number} options.minLength
 */
function architectPasswordStrength({ wireField, minLength = 12, confirmationField = null, labels = { show: 'Show', hide: 'Hide' }, strengthLabels = ['Very weak', 'Weak', 'Fair', 'Strong', 'Very strong'], requirements = [] }) {
    return {
        score: 0,
        label: '',
        revealed: false,
        labels,
        checks: architectPasswordChecks('', minLength, requirements),

        init() {
            const value = this.$wire.get(wireField) ?? '';
            this.$refs.input.value = value;
            if (confirmationField && this.$refs.confirm) {
                this.$refs.confirm.value = this.$wire.get(confirmationField) ?? '';
            }
            this.evaluate(value);
        },

        toggleReveal() {
            this.revealed = !this.revealed;
        },

        onConfirmInput(value) {
            if (confirmationField) this.$wire.set(confirmationField, value);
        },

        onInput(value) {
            this.$wire.set(wireField, value);
            this.evaluate(value);
        },

        evaluate(value) {
            const v = value ?? '';
            let score = 0;
            if (v.length >= minLength) score++;
            if (v.length >= minLength + 4) score++;
            if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
            if (/\d/.test(v)) score++;
            if (/[^A-Za-z0-9]/.test(v)) score++;

            this.checks = architectPasswordChecks(v, minLength, requirements);
            this.score = Math.min(score, 4);
            this.label = v === '' ? '' : strengthLabels[this.score];

            const colors = ['#dc2626', '#d97706', '#eab308', '#16a34a', '#0ea5e9'];
            const meter = this.$refs.meter;
            if (!meter) return; // strength display switched off (showStrength(false))
            meter.style.setProperty('--arch-password-strength-width', v === '' ? '0%' : `${((this.score + 1) / 5) * 100}%`);
            meter.style.setProperty('--arch-password-strength-color', v === '' ? 'transparent' : colors[this.score]);
            meter.dataset.label = this.label;
        },
    };
}

/**
 * Returns a copy of `order` with the item at `index` moved by `delta` places, or null when the move
 * would fall off either end. Backs the keyboard and button alternatives to drag-and-drop reordering.
 *
 * @param {Array}  order
 * @param {number} index
 * @param {number} delta
 * @returns {Array|null}
 */
function architectMoveItem(order, index, delta) {
    const target = index + delta;
    if (index < 0 || index >= order.length || target < 0 || target >= order.length) return null;

    const next = [...order];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);

    return next;
}

/**
 * Shared native-drag-and-drop reorder logic backing both SortableListField
 * and RankingField — functionally identical (see RankingField's own
 * docblock), kept as two Alpine.data registrations purely so each field's
 * Blade view can use its own semantic component name.
 *
 * Deliberately uses the browser's native HTML5 drag-and-drop events rather
 * than a third-party library (Wave 1 dependency policy: no third-party
 * libs — Sortable.js is reserved for Wave 2's KanbanBoardField, which
 * needs cross-column dragging this simple single-list case doesn't).
 *
 * @param {Object}               options
 * @param {string}               options.wireField
 * @param {Object<string,string>} options.options  key => label pairs.
 */
function architectOrderableList({ wireField, options = {}, messages = { moved: ':item moved to position :position of :total' } }) {
    return {
        order: [],
        dragIndex: null,

        init() {
            // $el resolves to the element running the current handler, so keep the component root.
            this.listEl = this.$el;
            const existing = this.$wire.get(wireField);
            const keys = Object.keys(options);
            this.order = Array.isArray(existing) && existing.length
                ? existing.filter((k) => keys.includes(String(k)))
                : [...keys];
            keys.forEach((k) => { if (!this.order.includes(k)) this.order.push(k); });
        },

        label(key) {
            return options[key] ?? key;
        },

        onDragStart(index, event) {
            this.dragIndex = index;
            event.dataTransfer.effectAllowed = 'move';
        },

        onDragOver(event) {
            event.preventDefault();
        },

        onDrop(index) {
            if (this.dragIndex === null || this.dragIndex === index) return;
            const [moved] = this.order.splice(this.dragIndex, 1);
            this.order.splice(index, 0, moved);
            this.dragIndex = null;
            this.$wire.set(wireField, this.order);
        },

        status: '',

        /** Keyboard / button alternative to dragging: move the item `delta` places and announce it. */
        move(index, delta) {
            const next = architectMoveItem(this.order, index, delta);
            if (next === null) return;

            const key = this.order[index];
            this.order = next;
            this.$wire.set(wireField, this.order);
            const values = { item: this.label(key), position: index + delta + 1, total: this.order.length };
            this.status = messages.moved.replace(/:(\w+)/g, (match, name) => name in values ? String(values[name]) : match);
            this.restoreFocus(key);
        },

        /** Alpine re-renders the moved row, which drops focus; put it back once the DOM has settled. */
        restoreFocus(key) {
            const focus = () => {
                const items = Array.from(this.listEl.querySelectorAll('[data-orderable-item]'));
                const row = items.find((el) => el.dataset.key === String(key));
                if (row && document.activeElement !== row) row.focus();
            };

            this.$nextTick(() => {
                focus();
                setTimeout(focus, 0);
                setTimeout(focus, 80);
            });
        },

        onKey(index, event) {
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
            if (!event.altKey && !event.ctrlKey && !event.metaKey) return;

            event.preventDefault();
            this.move(index, event.key === 'ArrowUp' ? -1 : 1);
        },
    };
}

/**
 * Backs HierarchicalCheckboxTreeField — tri-state (indeterminate) checkbox
 * tree built with plain DOM APIs (no third-party lib, per Wave 1's
 * dependency policy). Selecting/deselecting a node cascades to every
 * descendant; a parent shows as indeterminate when only some descendants
 * are selected. The committed value is the flat array of every fully
 * selected node's key (branch or leaf), matching the field's docblock.
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {Array<Object>} options.tree
 */
function architectCheckboxTree({ wireField, tree = [] }) {
    return {
        selected: [],

        init() {
            this.selected = this.$wire.get(wireField) ?? [];
            this.renderTree();
        },

        descendantKeys(node) {
            const keys = [node.key];
            (node.children ?? []).forEach((child) => keys.push(...this.descendantKeys(child)));
            return keys;
        },

        toggle(node, checked) {
            const keys = this.descendantKeys(node);
            if (checked) {
                keys.forEach((k) => { if (!this.selected.includes(k)) this.selected.push(k); });
            } else {
                this.selected = this.selected.filter((k) => !keys.includes(k));
            }
            this.$wire.set(wireField, this.selected);
            this.renderTree();
        },

        renderTree() {
            const container = this.$refs.tree;
            container.innerHTML = '';
            tree.forEach((node) => container.appendChild(this.buildNode(node)));
        },

        buildNode(node) {
            const wrapper = document.createElement('div');
            wrapper.className = 'arch-checkbox-tree__node';

            const label = document.createElement('label');
            label.className = 'arch-checkbox-tree__label';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            const keys = this.descendantKeys(node);
            const selectedCount = keys.filter((k) => this.selected.includes(k)).length;
            checkbox.checked = selectedCount === keys.length;
            checkbox.indeterminate = selectedCount > 0 && selectedCount < keys.length;
            checkbox.addEventListener('change', (e) => this.toggle(node, e.target.checked));

            const text = document.createElement('span');
            text.textContent = node.label;

            label.append(checkbox, text);
            wrapper.append(label);

            if (node.children?.length) {
                const children = document.createElement('div');
                children.className = 'arch-checkbox-tree__children';
                node.children.forEach((child) => children.appendChild(this.buildNode(child)));
                wrapper.append(children);
            }

            return wrapper;
        },
    };
}

/**
 * Maps a key press to the new value of a slider-role widget, following the WAI-ARIA slider pattern
 * (arrows step, PageUp/PageDown take ten steps, Home/End jump to the limits). Returns null for keys
 * the widget should ignore, so callers only preventDefault() on keys they actually handle.
 *
 * @param {string} key
 * @param {number} value  Current value.
 * @param {number} min
 * @param {number} max
 * @param {number} step
 * @returns {number|null}
 */
function architectSliderKeyValue(key, value, min, max, step) {
    const clamp = (v) => Math.min(max, Math.max(min, Math.round(v * 1e6) / 1e6));

    switch (key) {
        case 'ArrowRight':
        case 'ArrowUp':
            return clamp(value + step);
        case 'ArrowLeft':
        case 'ArrowDown':
            return clamp(value - step);
        case 'PageUp':
            return clamp(value + step * 10);
        case 'PageDown':
            return clamp(value - step * 10);
        case 'Home':
            return min;
        case 'End':
            return max;
        default:
            return null;
    }
}

/**
 * Backs DialKnobField — a draggable rotational control (pointer drag maps
 * to a 270° sweep between min/max), built with plain DOM/pointer-event
 * APIs (no third-party lib, per Wave 1's dependency policy).
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {number} options.min
 * @param {number} options.max
 * @param {string} options.label  Accessible name for the slider.
 */
function architectDialKnob({ wireField, min = 0, max = 100, label = '' }) {
    return {
        value: 0,
        angle: 0,

        init() {
            this.value = this.$wire.get(wireField) ?? min;
            this.angle = this.angleFor(this.value);

            const container = this.$refs.dial;
            container.classList.add('arch-dial-knob__face');

            this.pointerEl = document.createElement('div');
            this.pointerEl.className = 'arch-dial-knob__pointer';

            this.readoutEl = document.createElement('span');
            this.readoutEl.className = 'arch-dial-knob__value';

            container.append(this.pointerEl, this.readoutEl);
            this.faceEl = container;

            container.setAttribute('role', 'slider');
            container.tabIndex = 0;
            container.setAttribute('aria-valuemin', String(min));
            container.setAttribute('aria-valuemax', String(max));
            if (label) container.setAttribute('aria-label', label);
            this.paint();

            container.addEventListener('pointerdown', (event) => this.startDrag(event, container));
            container.addEventListener('keydown', (event) => this.onKey(event));
        },

        stepSize() {
            return max - min >= 100 ? 1 : (max - min) / 100;
        },

        onKey(event) {
            const next = architectSliderKeyValue(event.key, this.value, min, max, this.stepSize());
            if (next === null) return;

            event.preventDefault();
            this.setValue(next);
        },

        setValue(value) {
            this.value = value;
            this.angle = this.angleFor(value);
            this.paint();
            this.$wire.set(wireField, value);
        },

        angleFor(value) {
            const ratio = (value - min) / (max - min);
            return ratio * 270 - 135;
        },

        paint() {
            this.pointerEl.style.transform = `rotate(${this.angle}deg)`;
            this.readoutEl.textContent = Math.round(this.value * 100) / 100;
            this.faceEl.setAttribute('aria-valuenow', String(Math.round(this.value * 100) / 100));
        },

        startDrag(event, container) {
            const rect = container.getBoundingClientRect();
            const center = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };

            const onMove = (moveEvent) => {
                const dx = moveEvent.clientX - center.x;
                const dy = moveEvent.clientY - center.y;
                let deg = Math.atan2(dy, dx) * (180 / Math.PI) + 90;
                if (deg > 180) deg -= 360;
                deg = Math.max(-135, Math.min(135, deg));

                this.angle = deg;
                this.value = min + ((deg + 135) / 270) * (max - min);
                this.paint();
                this.$wire.set(wireField, this.value);
            };

            const onUp = () => {
                document.removeEventListener('pointermove', onMove);
                document.removeEventListener('pointerup', onUp);
            };

            document.addEventListener('pointermove', onMove);
            document.addEventListener('pointerup', onUp);
        },
    };
}

/**
 * Formats masked text inputs as the user types against a
 * simple placeholder-token mask (`9` = digit, `A` = letter, `*` =
 * alphanumeric, any other character is a literal), inserted automatically.
 * Plain vanilla JS per Wave 1's no-third-party-libs dependency policy.
 *
 * @param {Object}      options
 * @param {string}      options.wireField
 * @param {string|null} options.mask
 */
function architectInputMask({ wireField, mask = null }) {
    return {
        init() {
            const value = this.$wire.get(wireField) ?? '';
            this.$el.value = mask ? this.applyMask(value) : value;
        },

        onInput(event) {
            const masked = mask ? this.applyMask(event.target.value) : event.target.value;
            event.target.value = masked;
            this.$wire.set(wireField, masked);
        },

        applyMask(value) {
            if (mask === 'phone') {
                const normalized = String(value ?? '').replace(/[^\d+]/g, '');
                const prefix = normalized.startsWith('+') ? '+' : '';

                return prefix + normalized.replace(/\D/g, '').slice(0, 15);
            }

            if (mask === 'regex') {
                return String(value ?? '');
            }

            const pattern = mask === 'sort_code' ? '99-99-99' : mask;
            const input = String(value ?? '').replace(/[^A-Za-z0-9]/g, '');
            let result = '';
            let i = 0;

            for (let m = 0; m < pattern.length && i < input.length; m++) {
                const token = pattern[m];
                const matches = (char) => (token === '9' && /\d/.test(char))
                    || (token === 'A' && /[A-Za-z]/.test(char))
                    || (token === '*');

                if (token === '9' || token === 'A' || token === '*') {
                    while (i < input.length && !matches(input[i])) i++;
                    if (i < input.length) {
                        result += input[i];
                        i++;
                    }
                } else {
                    result += token;
                }
            }

            return result;
        },
    };
}

/**
 * Backs KanbanBoardField — drag-between-columns board (ARCHITECT_IMPROVEMENT_PLAN.md
 * Phase 1 Wave 2). Uses SortableJS (per the Wave 2 dependency policy table)
 * since, unlike Wave 1's single-list Ranking/SortableList, this needs
 * cross-column dragging that native HTML5 drag-and-drop makes painful to
 * implement correctly (drop-target detection across sibling containers).
 *
 * @param {Object}               options
 * @param {string}               options.wireField
 * @param {Array<string>}        options.columns
 * @param {Object<string,string>} options.items  itemKey => card label.
 */
function architectKanbanBoard({ wireField, columns = [], items = {}, directionAwareKeyboard = false, messages = {
    instructions: 'Press Alt and an arrow key to move this card between columns or within its column.',
    moved: ':item moved to :column, position :position of :total',
} }) {
    const formatMessage = (template, values) => String(template).replace(/:(\w+)/g, (match, name) => name in values ? String(values[name]) : match);
    return {
        board: {},
        sortables: [],
        stopMotion: null,

        init() {
            // $el resolves to the element running the current handler, so keep the board root.
            this.boardEl = this.$el;
            this.statusEl = this.$refs.status ?? null;
            const stored = this.$wire.get(wireField);
            this.board = stored && Object.keys(stored).length > 0
                ? stored
                : { [columns[0]]: Object.keys(items), ...Object.fromEntries(columns.slice(1).map((c) => [c, []])) };

            this.boardEl.querySelectorAll('[data-column-items]').forEach((container) => {
                const column = container.dataset.columnItems;
                (this.board[column] ?? []).forEach((itemKey) => container.appendChild(this.buildCard(itemKey)));

                this.sortables.push(Sortable.create(container, {
                    group: `architect-kanban-${wireField}`,
                    animation: 150,
                    onEnd: () => this.syncBoard(),
                }));
            });
            this.stopMotion = observeSortableMotion(this.sortables);
        },

        destroy() {
            this.stopMotion?.();
            this.sortables.forEach((sortable) => sortable.destroy());
        },

        buildCard(itemKey) {
            const card = document.createElement('div');
            card.className = 'arch-kanban-board__card';
            card.dataset.item = itemKey;
            card.textContent = items[itemKey] ?? itemKey;
            card.tabIndex = 0;
            card.setAttribute('role', 'listitem');
            card.setAttribute('aria-description', messages.instructions);
            card.addEventListener('keydown', (event) => this.onCardKey(card, event));

            return card;
        },

        /**
         * Keyboard alternative to dragging: Alt+Left/Right moves a card to the neighbouring column
         * (keeping its row where possible), Alt+Up/Down reorders it within its column.
         */
        onCardKey(card, event) {
            if (!event.altKey || !event.key.startsWith('Arrow')) return;

            const columnsEl = Array.from(this.boardEl.querySelectorAll('[data-column-items]'));
            const from = columnsEl.indexOf(card.parentElement);
            const rows = Array.from(card.parentElement.children);
            const row = rows.indexOf(card);
            const rtl = directionAwareKeyboard && getComputedStyle(this.boardEl).direction === 'rtl';
            const move = architectKanbanMove(event.key, from, row, columnsEl.map((c) => c.children.length - (c === card.parentElement ? 1 : 0)), rtl);
            if (move === null) return;

            event.preventDefault();
            const target = columnsEl[move.column];
            const siblings = Array.from(target.children).filter((el) => el !== card);
            target.insertBefore(card, siblings[move.row] ?? null);
            card.focus();
            this.syncBoard();

            const title = target.closest('[data-column]')?.dataset.column ?? '';
            if (this.statusEl) {
                const values = { item: card.textContent, column: title, position: move.row + 1, total: target.children.length };
                this.statusEl.textContent = formatMessage(messages.moved, values);
            }
        },

        syncBoard() {
            const board = {};
            this.boardEl.querySelectorAll('[data-column-items]').forEach((container) => {
                board[container.dataset.columnItems] = Array.from(container.children).map((el) => el.dataset.item);
            });
            this.board = board;
            this.$wire.set(wireField, board);
        },
    };
}

/**
 * Backs ImageComparisonSliderField — draggable divider between a before
 * and after image, using Pointer Events (no third-party lib — Wave 2's
 * dependency table flags this one as "likely no dependency needed").
 *
 * @param {Object}      options
 * @param {string}      options.wireField
 * @param {string|null} options.beforeImageUrl
 * @param {string|null} options.afterImageUrl
 * @param {string}      options.label  Accessible name for the divider.
 */
function architectImageComparisonSlider({ wireField, beforeImageUrl = null, afterImageUrl = null, beforeLabel = '', afterLabel = '', label = '', defaultLabel = '' }) {
    return {
        position: 50,

        init() {
            this.position = this.$wire.get(wireField) ?? 50;

            const container = this.$refs.slider;
            container.classList.add('arch-image-comparison-slider__container');

            const before = document.createElement('img');
            before.className = 'arch-image-comparison-slider__before';
            before.src = beforeImageUrl ?? '';
            before.alt = beforeLabel;

            const afterWrap = document.createElement('div');
            afterWrap.className = 'arch-image-comparison-slider__after-wrap';
            const after = document.createElement('img');
            after.className = 'arch-image-comparison-slider__after';
            after.src = afterImageUrl ?? '';
            after.alt = afterLabel;
            afterWrap.appendChild(after);

            const handle = document.createElement('div');
            handle.className = 'arch-image-comparison-slider__handle';
            handle.tabIndex = 0;
            handle.setAttribute('role', 'slider');
            handle.setAttribute('aria-orientation', 'horizontal');
            handle.setAttribute('aria-valuemin', '0');
            handle.setAttribute('aria-valuemax', '100');
            handle.setAttribute('aria-label', label || defaultLabel);

            container.append(before, afterWrap, handle);
            this._afterWrap = afterWrap;
            this._handle = handle;
            this.updatePosition(this.position);

            let dragging = false;
            const move = (clientX) => {
                const rect = container.getBoundingClientRect();
                const pct = Math.min(100, Math.max(0, ((clientX - rect.left) / rect.width) * 100));
                this.updatePosition(pct);
                this.$wire.set(wireField, pct);
            };

            handle.addEventListener('pointerdown', (e) => {
                dragging = true;
                handle.setPointerCapture(e.pointerId);
            });
            handle.addEventListener('pointermove', (e) => { if (dragging) move(e.clientX); });
            handle.addEventListener('pointerup', () => { dragging = false; });
            handle.addEventListener('keydown', (e) => {
                const next = architectSliderKeyValue(e.key, this.position, 0, 100, e.shiftKey ? 10 : 1);
                if (next === null) return;

                e.preventDefault();
                this.updatePosition(next);
                this.$wire.set(wireField, next);
            });
        },

        updatePosition(pct) {
            this.position = pct;
            this._afterWrap.style.width = `${pct}%`;
            this._handle.style.left = `${pct}%`;
            this._handle.setAttribute('aria-valuenow', String(Math.round(pct)));
        },
    };
}

/**
 * Backs GradientEditorField — multi-stop CSS linear-gradient editor
 * (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 2, "extends existing
 * ColorPicker patterns" — plain <input type="color"> per stop, no
 * third-party lib).
 *
 * @param {Object} options
 * @param {string} options.wireField
 */
function architectGradientEditor({ wireField, labels = {} }) {
    return {
        angle: 90,
        stops: [],

        init() {
            const stored = this.$wire.get(wireField);
            this.angle = stored?.angle ?? 90;
            this.stops = stored?.stops?.length ? stored.stops : [
                { color: '#3b82f6', position: 0 },
                { color: '#8b5cf6', position: 100 },
            ];
            this.$refs.angle.value = this.angle;
            this.render();
        },

        onAngleInput(value) {
            this.angle = Number(value);
            this.sync(false);
        },

        addStop() {
            this.stops.push({ color: '#ffffff', position: 50 });
            this.sync();
        },

        removeStop(index) {
            this.stops.splice(index, 1);
            this.sync();
        },

        updateStop(index, key, value) {
            this.stops[index][key] = key === 'position' ? Number(value) : value;
            // Keep the stop inputs in place: rebuilding them here would drop keyboard focus mid-adjustment.
            this.sync(false);
        },

        sync(rebuild = true) {
            this.$wire.set(wireField, { angle: this.angle, stops: this.stops });
            this.$refs.preview.style.background = this.gradientCss();
            if (rebuild) this.render();
        },

        gradientCss() {
            const stops = [...this.stops]
                .sort((a, b) => a.position - b.position)
                .map((s) => `${s.color} ${s.position}%`)
                .join(', ');

            return `linear-gradient(${this.angle}deg, ${stops})`;
        },

        render() {
            this.$refs.preview.style.background = this.gradientCss();

            const container = this.$refs.stops;
            container.innerHTML = '';
            this.stops.forEach((stop, index) => {
                const row = document.createElement('div');
                row.className = 'arch-gradient-editor__stop';

                const color = document.createElement('input');
                color.type = 'color';
                color.value = stop.color;
                color.setAttribute('aria-label', architectFormatMessage(labels.stopColor, { number: index + 1 }));
                color.addEventListener('input', (e) => this.updateStop(index, 'color', e.target.value));

                const position = document.createElement('input');
                position.type = 'range';
                position.min = 0;
                position.max = 100;
                position.value = stop.position;
                position.setAttribute('aria-label', architectFormatMessage(labels.stopPosition, { number: index + 1 }));
                position.addEventListener('input', (e) => this.updateStop(index, 'position', e.target.value));

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'arch-btn-close';
                remove.textContent = '×';
                remove.setAttribute('aria-label', architectFormatMessage(labels.removeStop, { number: index + 1 }));
                remove.addEventListener('click', () => this.removeStop(index));

                row.append(color, position, remove);
                container.appendChild(row);
            });
        },
    };
}

/**
 * Backs EntityPickerField — richer templated search results (avatar,
 * subtitle) than the plain-label LookupField/architectCombobox
 * (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 2). Expects searchUrl's
 * JSON response as `[{id, label, subtitle?, avatar?}, ...]`.
 *
 * @param {Object}  options
 * @param {string}  options.wireField
 * @param {string|null} options.searchUrl
 * @param {boolean} options.multiple
 */
function architectEntityPicker({ wireField, searchUrl = null, multiple = false }) {
    return {
        results: [],
        selected: multiple ? [] : null,
        _debounce: null,

        init() {
            this.selected = this.$wire.get(wireField) ?? (multiple ? [] : null);
            this.$refs.search.addEventListener('input', (e) => {
                clearTimeout(this._debounce);
                this._debounce = setTimeout(() => this.search(e.target.value), 250);
            });
        },

        async search(term) {
            if (!searchUrl) return;
            try {
                const response = await fetch(`${searchUrl}?q=${encodeURIComponent(term)}`);
                const data = await response.json();
                this.results = Array.isArray(data) ? data : (data.results ?? []);
            } catch {
                this.results = [];
            }
            this.render();
        },

        select(result) {
            if (multiple) {
                if (!this.selected.includes(result.id)) this.selected.push(result.id);
            } else {
                this.selected = result.id;
            }
            this.$wire.set(wireField, this.selected);
            this.render();
        },

        render() {
            const container = this.$refs.results;
            container.innerHTML = '';
            this.results.forEach((result) => {
                const card = document.createElement('div');
                card.className = 'arch-entity-picker__card';
                card.dataset.selected = String(multiple ? this.selected.includes(result.id) : this.selected === result.id);

                if (result.avatar) {
                    const avatar = document.createElement('img');
                    avatar.className = 'arch-entity-picker__avatar';
                    avatar.src = result.avatar;
                    card.appendChild(avatar);
                }

                const text = document.createElement('div');
                const label = document.createElement('div');
                label.className = 'arch-entity-picker__label';
                label.textContent = result.label;
                text.appendChild(label);

                if (result.subtitle) {
                    const subtitle = document.createElement('div');
                    subtitle.className = 'arch-entity-picker__subtitle';
                    subtitle.textContent = result.subtitle;
                    text.appendChild(subtitle);
                }

                card.appendChild(text);
                card.addEventListener('click', () => this.select(result));
                container.appendChild(card);
            });
        },
    };
}

/**
 * Backs RelationshipPickerField — links this record to another
 * record/event/entity of a chosen type (ARCHITECT_IMPROVEMENT_PLAN.md
 * Phase 1 Wave 2). searchUrl receives `?type=...&q=...`.
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.allowedTypes
 * @param {string|null}   options.searchUrl
 */
function architectRelationshipPicker({ wireField, allowedTypes = [], searchUrl = null }) {
    return {
        results: [],
        _debounce: null,

        init() {
            const stored = this.$wire.get(wireField);
            if (stored?.type) this.$refs.type.value = stored.type;
        },

        onTypeChanged() {
            this.search(this.$refs.search.value);
        },

        onSearchInput(value) {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => this.search(value), 250);
        },

        async search(term) {
            if (!searchUrl) return;
            const type = this.$refs.type.value;
            try {
                const response = await fetch(`${searchUrl}?type=${encodeURIComponent(type)}&q=${encodeURIComponent(term)}`);
                const data = await response.json();
                this.results = Array.isArray(data) ? data : (data.results ?? []);
            } catch {
                this.results = [];
            }
            this.render();
        },

        select(result) {
            const value = { type: this.$refs.type.value, id: result.id };
            this.$wire.set(wireField, value);
        },

        render() {
            const container = this.$refs.results;
            container.innerHTML = '';
            this.results.forEach((result) => {
                const item = document.createElement('div');
                item.className = 'arch-relationship-picker__result';
                item.textContent = result.label ?? String(result.id);
                item.addEventListener('click', () => this.select(result));
                container.appendChild(item);
            });
        },
    };
}

/**
 * Backs TemplateEditorField — `{{ variable }}` placeholder editor with a
 * click-to-insert variable list and a structural preview that highlights
 * recognized vs. unrecognized tokens (ARCHITECT_IMPROVEMENT_PLAN.md Phase
 * 1 Wave 2). Never renders against real data — that's a host-app concern
 * per the field's own docblock — this only validates token names.
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.availableVariables
 */
function architectTemplateEditor({ wireField, availableVariables = [], labels = {} }) {
    return {
        init() {
            const value = this.$wire.get(wireField) ?? '';
            this.$refs.input.value = value;
            this.renderPreview(value);
        },

        onInput(value) {
            this.$wire.set(wireField, value);
            this.renderPreview(value);
        },

        insertVariable(name) {
            const input = this.$refs.input;
            const token = `{{ ${name} }}`;
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? input.value.length;
            input.value = input.value.slice(0, start) + token + input.value.slice(end);
            input.dispatchEvent(new Event('input', { bubbles: true }));
            this.onInput(input.value);
        },

        renderPreview(value) {
            const escaped = value.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);
            const highlighted = escaped.replace(/\{\{\s*([\w.]+)\s*\}\}/g, (match, name) => {
                const known = availableVariables.includes(name);
                const cls = known ? 'arch-template-editor__token--known' : 'arch-template-editor__token--unknown';

                return `<span class="${cls}">${match}</span>`;
            });
            if (highlighted) {
                this.$refs.preview.innerHTML = highlighted;
            } else {
                const preview = document.createElement('em');
                preview.textContent = labels.preview;
                this.$refs.preview.replaceChildren(preview);
            }
        },
    };
}

/**
 * Backs MentionEditorField — @mention autocomplete via Tribute.js over a
 * native single-line input. Expects
 * mentionableUrl's JSON response as `[{key, value}, ...]` (Tribute's
 * native shape).
 *
 * @param {Object}      options
 * @param {string}      options.wireField
 * @param {string|null} options.mentionableUrl
 */
function architectMentionEditor({ wireField, mentionableUrl = null }) {
    return {
        init() {
            const input = this.$refs.input;
            input.value = this.$wire.get(wireField) ?? '';

            const tribute = new Tribute({
                menuContainer: this.$el,
                positionMenu: false,
                values: (text, cb) => {
                    if (!mentionableUrl) {
                        cb([]);

                        return;
                    }

                    fetch(`${mentionableUrl}?q=${encodeURIComponent(text)}`)
                        .then((r) => r.json())
                        .then((data) => cb(Array.isArray(data) ? data : (data.results ?? [])))
                        .catch(() => cb([]));
                },
            });
            tribute.attach(input);

            input.addEventListener('input', () => this.$wire.set(wireField, input.value));
            input.addEventListener('tribute-replaced', () => this.$wire.set(wireField, input.value));
        },
    };
}

/**
 * Backs QueryBuilderField — recursive nested AND/OR condition-group
 * builder (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 4). Value shape:
 * {operator: 'and'|'or', conditions: Array<Condition|Group>}. Bespoke
 * imperative DOM (no library): the field never evaluates the tree
 * itself (host-app concern), so pulling in an evaluation library such
 * as json-logic-js would be dead weight.
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.availableFields
 */
function architectQueryBuilder({ wireField, availableFields = [], labels = {} }) {
    const emptyGroup = () => ({ operator: 'and', conditions: [] });
    const emptyCondition = () => ({ field: availableFields[0] ?? '', operator: '=', value: '' });

    return {
        root: emptyGroup(),

        init() {
            this.root = this.$wire.get(wireField) ?? emptyGroup();
            this.render();
        },

        commit() {
            this.$wire.set(wireField, this.root);
            this.render();
        },

        render() {
            const container = this.$refs.groups;
            container.innerHTML = '';
            container.appendChild(this.buildGroup(this.root, []));
        },

        groupAt(path) {
            return path.reduce((group, index) => group.conditions[index], this.root);
        },

        buildGroup(group, path) {
            const wrapper = document.createElement('div');
            wrapper.className = 'arch-query-builder__group';

            const toolbar = document.createElement('div');
            toolbar.className = 'arch-query-builder__group-toolbar';

            const operatorSelect = document.createElement('select');
            operatorSelect.className = 'arch-select';
            operatorSelect.ariaLabel = labels.groupOperator ?? 'Group operator';
            ['and', 'or'].forEach((op) => {
                const option = document.createElement('option');
                option.value = op;
                option.textContent = op.toUpperCase();
                option.selected = group.operator === op;
                operatorSelect.appendChild(option);
            });
            operatorSelect.addEventListener('change', () => {
                group.operator = operatorSelect.value;
                this.commit();
            });
            toolbar.appendChild(operatorSelect);

            const addConditionBtn = document.createElement('button');
            addConditionBtn.type = 'button';
            addConditionBtn.className = 'arch-button';
            addConditionBtn.dataset.variant = 'outline';
            addConditionBtn.dataset.size = 'sm';
            addConditionBtn.textContent = labels.addCondition;
            addConditionBtn.addEventListener('click', () => {
                group.conditions.push(emptyCondition());
                this.commit();
            });
            toolbar.appendChild(addConditionBtn);

            const addGroupBtn = document.createElement('button');
            addGroupBtn.type = 'button';
            addGroupBtn.className = 'arch-button';
            addGroupBtn.dataset.variant = 'outline';
            addGroupBtn.dataset.size = 'sm';
            addGroupBtn.textContent = labels.addGroup;
            addGroupBtn.addEventListener('click', () => {
                group.conditions.push(emptyGroup());
                this.commit();
            });
            toolbar.appendChild(addGroupBtn);

            wrapper.appendChild(toolbar);

            const rows = document.createElement('div');
            rows.className = 'arch-query-builder__rows';
            group.conditions.forEach((entry, index) => {
                const row = 'conditions' in entry
                    ? this.buildGroup(entry, [...path, index])
                    : this.buildCondition(entry, group, index);
                rows.appendChild(row);
            });
            wrapper.appendChild(rows);

            return wrapper;
        },

        buildCondition(condition, parentGroup, index) {
            const row = document.createElement('div');
            row.className = 'arch-query-builder__condition';

            const fieldSelect = document.createElement('select');
            fieldSelect.className = 'arch-select';
            fieldSelect.ariaLabel = labels.field ?? 'Field';
            availableFields.forEach((f) => {
                const option = document.createElement('option');
                option.value = f;
                option.textContent = f;
                option.selected = condition.field === f;
                fieldSelect.appendChild(option);
            });
            fieldSelect.addEventListener('change', () => {
                condition.field = fieldSelect.value;
                this.commit();
            });
            row.appendChild(fieldSelect);

            const operatorSelect = document.createElement('select');
            operatorSelect.className = 'arch-select';
            operatorSelect.ariaLabel = labels.operator ?? 'Operator';
            ['=', '!=', '>', '>=', '<', '<=', 'contains'].forEach((op) => {
                const option = document.createElement('option');
                option.value = op;
                option.textContent = op;
                option.selected = condition.operator === op;
                operatorSelect.appendChild(option);
            });
            operatorSelect.addEventListener('change', () => {
                condition.operator = operatorSelect.value;
                this.commit();
            });
            row.appendChild(operatorSelect);

            const valueInput = document.createElement('input');
            valueInput.type = 'text';
            valueInput.className = 'arch-input';
            valueInput.ariaLabel = labels.value ?? 'Value';
            valueInput.value = condition.value ?? '';
            valueInput.addEventListener('input', () => {
                condition.value = valueInput.value;
                this.commit();
            });
            row.appendChild(valueInput);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'arch-repeater__remove';
            removeBtn.textContent = labels.remove;
            removeBtn.addEventListener('click', () => {
                parentGroup.conditions.splice(index, 1);
                this.commit();
            });
            row.appendChild(removeBtn);

            return row;
        },
    };
}

/**
 * Backs RulesWorkflowBuilderField — ordered node list + from/to edge
 * list (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 4). Deliberately a
 * structured list builder rather than a drag-positioned canvas: the
 * field's own value shape has no (x, y) coordinates (unlike
 * NodeGraphEditorField), so a full 2D canvas would be surface without
 * substance. No json-logic-js: the field only builds the node/edge
 * data, it never evaluates it (host-app concern).
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.availableNodeTypes
 */
function architectRulesWorkflowBuilder({ wireField, availableNodeTypes = [], messages = {
    addNodes: 'Add at least two nodes to connect them.',
    allConnected: 'Every pair of nodes is already connected.',
    remove: 'Remove',
    nodeType: 'Node type',
    nodeConfiguration: 'Node configuration',
    fromNode: 'From node',
    toNode: 'To node',
} }) {
    let nodeSeq = 0;

    return {
        nodes: [],
        edges: [],

        init() {
            const initial = this.$wire.get(wireField) ?? { nodes: [], edges: [] };
            this.nodes = initial.nodes ?? [];
            this.edges = initial.edges ?? [];
            nodeSeq = this.nodes.length;
            this.render();
        },

        commit() {
            this.$wire.set(wireField, { nodes: this.nodes, edges: this.edges });
            this.render();
        },

        addNode() {
            this.nodes.push({ id: `node-${nodeSeq++}`, type: availableNodeTypes[0] ?? '', config: {} });
            this.commit();
        },

        get nextEdge() {
            for (const from of this.nodes) {
                for (const to of this.nodes) {
                    if (from.id !== to.id && !this.edges.some((edge) => edge.from === from.id && edge.to === to.id)) {
                        return { from: from.id, to: to.id };
                    }
                }
            }

            return null;
        },

        get canAddEdge() {
            return this.nextEdge !== null;
        },

        get edgeHint() {
            return this.nodes.length < 2
                ? messages.addNodes
                : messages.allConnected;
        },

        addEdge() {
            const edge = this.nextEdge;
            if (edge === null) return;
            this.edges.push(edge);
            this.commit();
        },

        render() {
            this.renderNodes();
            this.renderEdges();
        },

        renderNodes() {
            const container = this.$refs.nodes;
            container.innerHTML = '';
            this.nodes.forEach((node, index) => {
                const row = document.createElement('div');
                row.className = 'arch-rules-workflow-builder__node';

                const idLabel = document.createElement('span');
                idLabel.className = 'arch-badge';
                idLabel.dataset.color = 'primary';
                idLabel.dataset.variant = 'soft';
                idLabel.dataset.size = 'md';
                idLabel.textContent = node.id;
                row.appendChild(idLabel);

                const typeSelect = document.createElement('select');
                typeSelect.className = 'arch-select';
                typeSelect.ariaLabel = messages.nodeType;
                availableNodeTypes.forEach((type) => {
                    const option = document.createElement('option');
                    option.value = type;
                    option.textContent = type;
                    option.selected = node.type === type;
                    typeSelect.appendChild(option);
                });
                typeSelect.addEventListener('change', () => {
                    node.type = typeSelect.value;
                    this.commit();
                });
                row.appendChild(typeSelect);

                const configInput = document.createElement('input');
                configInput.type = 'text';
                configInput.className = 'arch-input arch-input--code';
                configInput.ariaLabel = messages.nodeConfiguration;
                configInput.value = JSON.stringify(node.config ?? {});
                configInput.addEventListener('change', () => {
                    try {
                        node.config = JSON.parse(configInput.value || '{}');
                        this.commit();
                    } catch {
                        configInput.value = JSON.stringify(node.config ?? {});
                    }
                });
                row.appendChild(configInput);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'arch-button';
                removeBtn.dataset.variant = 'outline';
                removeBtn.dataset.color = 'danger';
                removeBtn.dataset.size = 'sm';
                removeBtn.textContent = messages.remove;
                removeBtn.addEventListener('click', () => {
                    this.nodes.splice(index, 1);
                    this.edges = this.edges.filter((e) => e.from !== node.id && e.to !== node.id);
                    this.commit();
                });
                row.appendChild(removeBtn);

                container.appendChild(row);
            });
        },

        renderEdges() {
            const container = this.$refs.edges;
            container.innerHTML = '';
            this.edges.forEach((edge, index) => {
                const row = document.createElement('div');
                row.className = 'arch-rules-workflow-builder__edge';

                const fromSelect = this.nodeSelect(edge.from, (value) => { edge.from = value; this.commit(); }, messages.fromNode);
                const toSelect = this.nodeSelect(edge.to, (value) => { edge.to = value; this.commit(); }, messages.toNode);
                row.appendChild(fromSelect);

                const arrow = document.createElement('span');
                arrow.textContent = '→';
                row.appendChild(arrow);
                row.appendChild(toSelect);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'arch-button';
                removeBtn.dataset.variant = 'outline';
                removeBtn.dataset.color = 'danger';
                removeBtn.dataset.size = 'sm';
                removeBtn.textContent = messages.remove;
                removeBtn.addEventListener('click', () => {
                    this.edges.splice(index, 1);
                    this.commit();
                });
                row.appendChild(removeBtn);

                container.appendChild(row);
            });
        },

        nodeSelect(selectedId, onChange, label) {
            const select = document.createElement('select');
            select.className = 'arch-select';
            select.ariaLabel = label;
            this.nodes.forEach((node) => {
                const option = document.createElement('option');
                option.value = node.id;
                option.textContent = node.id;
                option.selected = node.id === selectedId;
                select.appendChild(option);
            });
            select.addEventListener('change', () => onChange(select.value));

            return select;
        },
    };
}

/**
 * Backs SchemaDrivenObjectEditorField — renders one input per JSON
 * Schema property, recursing into nested `type: object` properties
 * (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 4). Bespoke, no
 * JSON-schema-form library per the dependency policy table.
 *
 * @param {Object} options
 * @param {string} options.wireField
 * @param {Object} options.schema  A JSON Schema object.
 */
function architectSchemaDrivenObjectEditor({ wireField, schema = {} }) {
    return {
        data: {},

        init() {
            this.data = this.$wire.get(wireField) ?? {};
            this.render();
        },

        commit() {
            this.$wire.set(wireField, this.data);
        },

        render() {
            const container = this.$refs.form;
            container.innerHTML = '';
            container.appendChild(this.buildObject(schema, this.data));
        },

        buildObject(objectSchema, target) {
            const wrapper = document.createElement('div');
            wrapper.className = 'arch-schema-driven-object-editor__object';
            const properties = objectSchema.properties ?? {};

            Object.entries(properties).forEach(([key, propSchema]) => {
                const field = document.createElement('label');
                field.className = 'arch-schema-driven-object-editor__field';

                const label = document.createElement('span');
                label.className = 'arch-field__label';
                label.textContent = propSchema.title ?? key;
                field.appendChild(label);

                field.appendChild(this.buildControl(propSchema, target, key));
                wrapper.appendChild(field);
            });

            return wrapper;
        },

        buildControl(propSchema, target, key) {
            if (propSchema.type === 'object') {
                target[key] = target[key] ?? {};

                return this.buildObject(propSchema, target[key]);
            }

            if (Array.isArray(propSchema.enum)) {
                const select = document.createElement('select');
                select.className = 'arch-select';
                propSchema.enum.forEach((value) => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = value;
                    option.selected = target[key] === value;
                    select.appendChild(option);
                });
                select.addEventListener('change', () => {
                    target[key] = select.value;
                    this.commit();
                });

                return select;
            }

            if (propSchema.type === 'boolean') {
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.checked = Boolean(target[key]);
                checkbox.addEventListener('change', () => {
                    target[key] = checkbox.checked;
                    this.commit();
                });

                return checkbox;
            }

            const input = document.createElement('input');
            input.type = propSchema.type === 'number' || propSchema.type === 'integer' ? 'number' : 'text';
            input.className = 'arch-input';
            input.value = target[key] ?? '';
            input.addEventListener('input', () => {
                target[key] = input.type === 'number' ? Number(input.value) : input.value;
                this.commit();
            });

            return input;
        },
    };
}

/**
 * Maps a key press on a graph node to an action: arrows move it (Shift moves further), Enter/Space
 * starts or completes a connection, Escape cancels one in progress, Delete/Backspace remove the node.
 * Returns null for keys that should be ignored.
 *
 * @param {string}  key
 * @param {boolean} shiftKey
 * @returns {{type: string, dx?: number, dy?: number}|null}
 */
function architectNodeKey(key, shiftKey) {
    const step = shiftKey ? 40 : 10;

    switch (key) {
        case 'ArrowLeft': return { type: 'move', dx: -step, dy: 0 };
        case 'ArrowRight': return { type: 'move', dx: step, dy: 0 };
        case 'ArrowUp': return { type: 'move', dx: 0, dy: -step };
        case 'ArrowDown': return { type: 'move', dx: 0, dy: step };
        case 'Enter':
        case ' ': return { type: 'connect' };
        case 'Escape': return { type: 'cancel' };
        case 'Delete':
        case 'Backspace': return { type: 'remove' };
        default: return null;
    }
}

/**
 * Backs NodeGraphEditorField — draggable, positioned nodes connected by
 * SVG edges (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 4). Value
 * shape: {nodes: Array<{id, type, x, y}>, edges: Array<{from, to}>}.
 * Bespoke Pointer Events canvas, no graph-visualization library per the
 * dependency policy table.
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.availableNodeTypes
 */
function architectNodeGraphEditor({ wireField, availableNodeTypes = [], messages = {
    nodeMoved: ':type moved to :x, :y',
    connected: 'Connected :from to :to',
    connecting: 'Connecting from :type. Move to another node and press Enter, or Escape to cancel.',
    connectionCancelled: 'Connection cancelled',
    nodeRemoved: ':type removed',
    connectionRemoved: 'Connection from :from to :to removed',
    instructions: 'Arrow keys move the node, Enter starts or completes a connection, Escape cancels, Delete removes it.',
    oneConnection: ':type :id, :count connection',
    multipleConnections: ':type :id, :count connections',
    remove: 'Remove',
    removeConnection: 'Remove connection from :from to :to',
} }) {
    let nodeSeq = 0;
    const formatMessage = (template, values) => String(template).replace(/:(\w+)/g, (match, name) => name in values ? String(values[name]) : match);

    return {
        nodes: [],
        edges: [],
        pendingConnection: null,
        status: '',

        init() {
            const initial = this.$wire.get(wireField) ?? { nodes: [], edges: [] };
            this.nodes = initial.nodes ?? [];
            this.edges = initial.edges ?? [];
            nodeSeq = this.nodes.length;
            this.render();
        },

        commit() {
            this.$wire.set(wireField, { nodes: this.nodes, edges: this.edges });
            this.renderEdges();
        },

        addNode(type) {
            this.nodes.push({ id: `node-${nodeSeq++}`, type, x: 20 + (this.nodes.length * 30) % 200, y: 20 + (this.nodes.length * 40) % 200 });
            this.commit();
            this.renderNodes();
        },

        beginConnection(nodeId) {
            this.pendingConnection = nodeId;
        },

        announce(message) {
            this.status = message;
            if (this.$refs.status) this.$refs.status.textContent = message;
        },

        removeNode(nodeId) {
            this.nodes = this.nodes.filter((n) => n.id !== nodeId);
            this.edges = this.edges.filter((e) => e.from !== nodeId && e.to !== nodeId);
            if (this.pendingConnection === nodeId) this.pendingConnection = null;
            this.commit();
            this.renderNodes();
        },

        /** Keyboard alternative to dragging, clicking and shift-clicking nodes. */
        onNodeKey(node, event) {
            const action = architectNodeKey(event.key, event.shiftKey);
            if (action === null) return;

            event.preventDefault();

            if (action.type === 'move') {
                node.x = Math.max(0, node.x + action.dx);
                node.y = Math.max(0, node.y + action.dy);
                this._focusNodeId = node.id;
                this.commit();
                this.renderNodes();
                this.announce(formatMessage(messages.nodeMoved, { type: node.type, x: node.x, y: node.y }));
            } else if (action.type === 'connect') {
                if (this.pendingConnection && this.pendingConnection !== node.id) {
                    const from = this.pendingConnection;
                    this.completeConnection(node.id);
                    this._focusNodeId = node.id;
                    this.renderNodes();
                    this.announce(formatMessage(messages.connected, { from, to: node.id }));
                } else {
                    this.beginConnection(node.id);
                    this._focusNodeId = node.id;
                    this.renderNodes();
                    this.announce(formatMessage(messages.connecting, { type: node.type }));
                }
            } else if (action.type === 'cancel') {
                this.pendingConnection = null;
                this._focusNodeId = node.id;
                this.renderNodes();
                this.announce(messages.connectionCancelled);
            } else if (action.type === 'remove') {
                this.removeNode(node.id);
                this.announce(formatMessage(messages.nodeRemoved, { type: node.type }));
                this.$refs.canvas.querySelector('.arch-node-graph-editor__node')?.focus();
            }
        },

        completeConnection(nodeId) {
            if (!this.pendingConnection || this.pendingConnection === nodeId) {
                this.pendingConnection = null;

                return;
            }
            const from = this.pendingConnection;
            this.pendingConnection = null;
            if (this.edges.some((e) => e.from === from && e.to === nodeId)) return;

            this.edges.push({ from, to: nodeId });
            this.commit();
        },

        removeEdge(index) {
            const [edge] = this.edges.splice(index, 1);
            if (!edge) return;

            this.commit();
            this.announce(formatMessage(messages.connectionRemoved, { from: edge.from, to: edge.to }));
        },

        render() {
            this.renderNodes();
            this.renderEdges();
        },

        renderNodes() {
            const canvas = this.$refs.canvas;
            canvas.querySelectorAll('.arch-node-graph-editor__node').forEach((el) => el.remove());

            this.nodes.forEach((node) => {
                const el = document.createElement('div');
                el.className = 'arch-node-graph-editor__node';
                el.style.left = `${node.x}px`;
                el.style.top = `${node.y}px`;
                el.textContent = `${node.type} (${node.id})`;
                el.tabIndex = 0;
                el.setAttribute('role', 'button');
                el.setAttribute('aria-pressed', String(this.pendingConnection === node.id));
                el.setAttribute('aria-description', messages.instructions);
                const links = this.edges.filter((e) => e.from === node.id || e.to === node.id).length;
                const connectionTemplate = links === 1 ? messages.oneConnection : messages.multipleConnections;
                el.setAttribute('aria-label', formatMessage(connectionTemplate, { type: node.type, id: node.id, count: links }));
                el.addEventListener('keydown', (event) => this.onNodeKey(node, event));

                el.addEventListener('click', (event) => {
                    if (event.shiftKey || (this.pendingConnection && this.pendingConnection !== node.id)) {
                        this.completeConnection(node.id);
                    } else {
                        this.beginConnection(node.id);
                    }
                });

                let dragging = false;
                el.addEventListener('pointerdown', (event) => {
                    dragging = true;
                    el.setPointerCapture(event.pointerId);
                });
                el.addEventListener('pointermove', (event) => {
                    if (!dragging) return;
                    const canvasRect = canvas.getBoundingClientRect();
                    node.x = Math.max(0, event.clientX - canvasRect.left - el.offsetWidth / 2);
                    node.y = Math.max(0, event.clientY - canvasRect.top - el.offsetHeight / 2);
                    el.style.left = `${node.x}px`;
                    el.style.top = `${node.y}px`;
                    this.renderEdges();
                });
                el.addEventListener('pointerup', () => {
                    if (!dragging) return;
                    dragging = false;
                    this.commit();
                });

                canvas.appendChild(el);
                if (this._focusNodeId === node.id) {
                    el.focus();
                    this._focusNodeId = null;
                }
            });
        },

        renderEdges() {
            const svg = this.$refs.svg;
            svg.innerHTML = '';

            this.edges.forEach((edge) => {
                const from = this.nodes.find((n) => n.id === edge.from);
                const to = this.nodes.find((n) => n.id === edge.to);
                if (!from || !to) return;

                const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
                line.setAttribute('x1', String(from.x + 40));
                line.setAttribute('y1', String(from.y + 16));
                line.setAttribute('x2', String(to.x + 40));
                line.setAttribute('y2', String(to.y + 16));
                line.setAttribute('class', 'arch-node-graph-editor__edge-line');
                svg.appendChild(line);
            });

            this.renderEdgeList();
        },

        /** Lists every connection with a remove button, so edges can be inspected and deleted without a pointer. */
        renderEdgeList() {
            const list = this.$refs.edgeList;
            if (!list) return;

            list.innerHTML = '';
            list.hidden = this.edges.length === 0;
            list.style.display = list.hidden ? 'none' : 'flex';

            this.edges.forEach((edge, index) => {
                const item = document.createElement('li');
                item.textContent = `${edge.from} → ${edge.to} `;

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'arch-button';
                remove.dataset.variant = 'ghost';
                remove.dataset.color = 'danger';
                remove.dataset.size = 'sm';
                remove.textContent = messages.remove;
                remove.setAttribute('aria-label', formatMessage(messages.removeConnection, { from: edge.from, to: edge.to }));
                remove.addEventListener('click', () => this.removeEdge(index));

                item.appendChild(remove);
                list.appendChild(item);
            });
        },
    };
}

/**
 * Backs DataMappingField — repeatable {source, destination, transform}
 * rows (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 4).
 *
 * @param {Object}        options
 * @param {string}        options.wireField
 * @param {Array<string>} options.sourceFields
 * @param {Array<string>} options.destinationFields
 */
function architectDataMapping({ wireField, sourceFields = [], destinationFields = [], labels = {} }) {
    return {
        rows: [],

        init() {
            this.rows = this.$wire.get(wireField) ?? [];
            this.render();
        },

        commit() {
            this.$wire.set(wireField, this.rows);
            this.render();
        },

        addRow() {
            this.rows.push({ source: sourceFields[0] ?? '', destination: destinationFields[0] ?? '', transform: null });
            this.commit();
        },

        render() {
            const container = this.$refs.rows;
            container.innerHTML = '';

            this.rows.forEach((row, index) => {
                const wrapper = document.createElement('div');
                wrapper.className = 'arch-data-mapping__row';

                const sourceSelect = this.optionSelect(sourceFields, row.source, (value) => { row.source = value; this.commit(); });
                wrapper.appendChild(sourceSelect);

                const arrow = document.createElement('span');
                arrow.textContent = '→';
                wrapper.appendChild(arrow);

                const destinationSelect = this.optionSelect(destinationFields, row.destination, (value) => { row.destination = value; this.commit(); });
                wrapper.appendChild(destinationSelect);

                const transformInput = document.createElement('input');
                transformInput.type = 'text';
                transformInput.className = 'arch-input';
                transformInput.placeholder = labels.transform;
                transformInput.value = row.transform ?? '';
                transformInput.addEventListener('input', () => {
                    row.transform = transformInput.value === '' ? null : transformInput.value;
                    this.commit();
                });
                wrapper.appendChild(transformInput);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'arch-button';
                removeBtn.dataset.variant = 'outline';
                removeBtn.dataset.color = 'danger';
                removeBtn.dataset.size = 'sm';
                removeBtn.textContent = labels.remove;
                removeBtn.addEventListener('click', () => {
                    this.rows.splice(index, 1);
                    this.commit();
                });
                wrapper.appendChild(removeBtn);

                container.appendChild(wrapper);
            });
        },

        optionSelect(values, selected, onChange) {
            const select = document.createElement('select');
            select.className = 'arch-select';
            values.forEach((value) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = value;
                option.selected = value === selected;
                select.appendChild(option);
            });
            select.addEventListener('change', () => onChange(select.value));

            return select;
        },
    };
}

/**
 * Backs CronScheduleBuilderField — friendly per-field schedule builder
 * that assembles a 5-field cron expression, validated (and previewed
 * via next-3-run-times) using cron-parser
 * (ARCHITECT_IMPROVEMENT_PLAN.md Phase 1 Wave 4). The builder UI itself
 * stays bespoke per the dependency policy table; cron-parser handles
 * only validation/next-run computation, matching its real strength
 * (correctly handling step values, ranges, and DST).
 *
 * @param {Object} options
 * @param {string} options.wireField
 */
function architectCronScheduleBuilder({ wireField, labels = {} }) {
    const fieldDefs = [
        { key: 'minute', label: labels.minute },
        { key: 'hour', label: labels.hour },
        { key: 'dayOfMonth', label: labels.dayOfMonth },
        { key: 'month', label: labels.month },
        { key: 'dayOfWeek', label: labels.dayOfWeek },
    ];

    return {
        parts: { minute: '*', hour: '*', dayOfMonth: '*', month: '*', dayOfWeek: '*' },

        init() {
            const existing = this.$wire.get(wireField) ?? '';
            const segments = existing.trim().split(/\s+/);
            if (segments.length === 5) {
                fieldDefs.forEach((def, index) => { this.parts[def.key] = segments[index]; });
            }
            this.render();
            this.commit();
        },

        expression() {
            return fieldDefs.map((def) => this.parts[def.key]).join(' ');
        },

        commit() {
            const expression = this.expression();
            this.$wire.set(wireField, expression);
            this.updatePreview(expression);
        },

        updatePreview(expression) {
            try {
                const interval = CronExpressionParser.parse(expression);
                const next = interval.take(3).map((date) => date.toString());
                this.$refs.preview.textContent = architectFormatMessage(labels.next, { times: next.join(', ') });
            } catch (error) {
                this.$refs.preview.textContent = architectFormatMessage(labels.invalidSchedule, { error: error.message });
            }
        },

        render() {
            const container = this.$refs.builder;
            container.innerHTML = '';

            fieldDefs.forEach((def) => {
                const label = document.createElement('label');
                label.className = 'arch-cron-schedule-builder__field';

                const span = document.createElement('span');
                span.className = 'arch-field__label';
                span.textContent = def.label;
                label.appendChild(span);

                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'arch-input arch-input--code';
                input.value = this.parts[def.key];
                input.addEventListener('input', () => {
                    this.parts[def.key] = input.value === '' ? '*' : input.value;
                    this.commit();
                });
                label.appendChild(input);

                container.appendChild(label);
            });
        },
    };
}

/**
 * Backs BlockEditor — same ordered-rows data model as Repeater/Builder
 * (`architectRepeater`), plus native HTML5 drag-and-drop reordering of
 * sections (the "canvas with draggable sections" presentation the class's
 * own docblock describes as BlockEditor's distinguishing feature over
 * Builder's static stacked order). Uses the same native-DnD approach as
 * `architectOrderableList` rather than SortableJS, since — like that
 * single-list case — this never needs cross-container dragging.
 *
 * @param {Object} options
 * @param {string} options.wireField
 */
function architectBlockEditor({ wireField }) {
    return {
        items: [],
        dragIndex: null,

        init() {
            this.items = this.$wire.get(wireField) ?? [];
            this.$watch('items', (value) => this.$wire.set(wireField, value));
        },

        add(row = {}) {
            this.items.push(row);
        },

        remove(index) {
            this.items.splice(index, 1);
        },

        onDragStart(index, event) {
            this.dragIndex = index;
            event.dataTransfer.effectAllowed = 'move';
        },

        onDrop(index) {
            if (this.dragIndex === null || this.dragIndex === index) return;
            const [moved] = this.items.splice(this.dragIndex, 1);
            this.items.splice(index, 0, moved);
            this.dragIndex = null;
        },
    };
}

/**
 * Installs delegated listeners that enforce Field::blockCopy() and Field::blockPaste(). The form
 * views mark a field's wrapper with `data-block-copy` / `data-block-paste`; copy and cut events from
 * inside such a wrapper, and paste events or text drops into it, are cancelled before any other
 * handler sees them. A bubbling `architect-clipboard-blocked` event ({detail: {action}}) is
 * dispatched so a host app can show a hint. Installed once per document.
 *
 * @param {Document} doc
 */
export function installClipboardGuards(doc = document) {
    if (doc.__architectClipboardGuards) return;
    doc.__architectClipboardGuards = true;

    const holderFor = (event, attribute) => {
        const target = event.target;
        const element = target && target.nodeType === 1 ? target : target?.parentElement ?? null;

        return element?.closest?.(`[${attribute}]`) ?? doc.activeElement?.closest?.(`[${attribute}]`) ?? null;
    };

    const guard = (attribute, action, applies = () => true) => (event) => {
        if (!applies(event)) return;

        const holder = holderFor(event, attribute);
        if (holder === null) return;

        event.preventDefault();
        event.stopPropagation();
        holder.dispatchEvent(new CustomEvent('architect-clipboard-blocked', { bubbles: true, detail: { action } }));
    };

    const blockCopy = guard('data-block-copy', 'copy');
    const blockPaste = guard('data-block-paste', 'paste');
    const textDrop = (event) => Array.from(event.dataTransfer?.types ?? []).some((type) => type === 'text/plain' || type === 'Text');
    const insertsFromClipboard = (event) => /^insertFrom(Paste|Drop|PasteAsQuotation)/.test(event.inputType ?? '');

    doc.addEventListener('copy', blockCopy, true);
    doc.addEventListener('cut', guard('data-block-copy', 'cut'), true);
    doc.addEventListener('paste', blockPaste, true);
    doc.addEventListener('drop', guard('data-block-paste', 'drop', textDrop), true);
    doc.addEventListener('beforeinput', guard('data-block-paste', 'paste', insertsFromClipboard), true);
}

/**
 * Backs AnnotationField — draws point/box annotations over a background
 * image using plain mouse events (no third-party lib). Coordinates are
 * stored as percentages of the canvas's own dimensions (not pixels), so
 * they stay meaningful regardless of the rendered image size. Polygon
 * annotations (mentioned in the field's value-shape docblock) aren't
 * drawable via this built-in UI yet — only `point` and `box` — a value
 * seeded programmatically with a `polygon` entry round-trips fine, it
 * just isn't editable here (same class of documented limitation as
 * Repeater's inline-only sub-fields, see repeater.blade.php).
 *
 * @param {Object}      options
 * @param {string}      options.wireField
 * @param {string|null} options.imageUrl
 */
function architectAnnotation({ wireField, imageUrl = null }) {
    return {
        imageUrl,
        mode: 'point',
        annotations: [],
        draft: null,
        _startX: 0,
        _startY: 0,

        init() {
            this.annotations = this.$wire.get(wireField) ?? [];
        },

        commit() {
            this.$wire.set(wireField, this.annotations);
        },

        _percent(event) {
            const rect = this.$refs.canvas.getBoundingClientRect();

            return {
                x: Math.min(100, Math.max(0, ((event.clientX - rect.left) / rect.width) * 100)),
                y: Math.min(100, Math.max(0, ((event.clientY - rect.top) / rect.height) * 100)),
            };
        },

        onMouseDown(event) {
            if (this.mode !== 'box') return;
            const { x, y } = this._percent(event);
            this._startX = x;
            this._startY = y;
            this.draft = { x, y, w: 0, h: 0 };
        },

        onMouseMove(event) {
            if (!this.draft) return;
            const { x, y } = this._percent(event);
            this.draft = {
                x: Math.min(this._startX, x),
                y: Math.min(this._startY, y),
                w: Math.abs(x - this._startX),
                h: Math.abs(y - this._startY),
            };
        },

        onMouseUp(event) {
            if (this.mode === 'point') {
                const { x, y } = this._percent(event);
                this.annotations.push({ type: 'point', coordinates: [x, y], label: '' });
                this.commit();

                return;
            }

            if (this.draft && this.draft.w > 1 && this.draft.h > 1) {
                this.annotations.push({ type: 'box', coordinates: [this.draft.x, this.draft.y, this.draft.w, this.draft.h], label: '' });
                this.commit();
            }
            this.draft = null;
        },

        remove(index) {
            this.annotations.splice(index, 1);
            this.commit();
        },
    };
}

/**
 * Returns the decoded byte count of a PNG Base64 data URL without allocating the decoded bytes.
 */
function architectSignatureDataUrlBytes(dataUrl) {
    if (typeof dataUrl !== 'string' || !dataUrl.startsWith('data:image/png;base64,')) return null;

    const payload = dataUrl.slice(dataUrl.indexOf(',') + 1);
    if (!payload || payload.length % 4 !== 0) return null;

    const padding = payload.endsWith('==') ? 2 : (payload.endsWith('=') ? 1 : 0);

    return (payload.length / 4) * 3 - padding;
}

/**
 * Backs SignaturePadField with pointer events shared by mouse, touch and pen. Livewire is updated only
 * when a pointer stroke ends (or when Undo/Clear commits), while the canvas and its undo history stay local.
 */
function architectSignaturePad({
    wireField,
    width = 640,
    height = 220,
    penColor = '#000000',
    backgroundColor = '#ffffff',
    strokeWidth = 2.5,
    maxBytes = 262144,
    locked = false,
    labels = {},
}) {
    const MAX_HISTORY = 20;

    return {
        canvas: null,
        context: null,
        activePointer: null,
        lastPoint: null,
        strokeStart: null,
        history: [],
        hasValue: false,
        error: '',
        status: '',
        supported: true,
        restoreToken: 0,
        locked,

        get canUndo() {
            return this.history.length > 0;
        },

        init() {
            this.canvas = this.$refs.canvas;
            this.context = this.canvas?.getContext?.('2d') ?? null;
            if (!this.canvas || !this.context) {
                this.supported = false;
                this.error = labels.unsupported;

                return;
            }

            this.paintEmpty();
            const existing = this.$wire.get(wireField);
            if (typeof existing === 'string' && existing !== '') {
                this.restore({ data: existing, hasValue: true }, false, labels.restored);
            }
        },

        paintEmpty() {
            if (!this.context || !this.canvas) return;

            this.context.clearRect(0, 0, width, height);
            this.context.fillStyle = backgroundColor;
            this.context.fillRect(0, 0, width, height);
            this.context.strokeStyle = penColor;
            this.context.lineWidth = strokeWidth;
            this.context.lineCap = 'round';
            this.context.lineJoin = 'round';
            this.hasValue = false;
        },

        snapshot() {
            return {
                data: this.hasValue ? this.canvas.toDataURL('image/png') : null,
                hasValue: this.hasValue,
            };
        },

        point(event) {
            const rect = this.canvas.getBoundingClientRect();
            return {
                x: Math.min(width, Math.max(0, ((event.clientX - rect.left) / rect.width) * width)),
                y: Math.min(height, Math.max(0, ((event.clientY - rect.top) / rect.height) * height)),
            };
        },

        start(event) {
            if (this.locked || !this.supported || this.activePointer !== null || event.isPrimary === false) return;
            if (event.pointerType === 'mouse' && event.button !== 0) return;

            event.preventDefault();
            this.error = '';
            this.status = '';
            this.activePointer = event.pointerId;
            this.strokeStart = this.snapshot();
            this.lastPoint = this.point(event);
            this.hasValue = true;
            this.canvas.setPointerCapture?.(event.pointerId);

            this.context.fillStyle = penColor;
            this.context.beginPath();
            this.context.arc(this.lastPoint.x, this.lastPoint.y, strokeWidth / 2, 0, Math.PI * 2);
            this.context.fill();
        },

        move(event) {
            if (event.pointerId !== this.activePointer || this.locked || !this.context) return;

            event.preventDefault();
            const samples = event.getCoalescedEvents?.();
            const events = samples?.length ? samples : [event];
            for (const sample of events) {
                const next = this.point(sample);
                this.context.strokeStyle = penColor;
                this.context.lineWidth = strokeWidth;
                this.context.beginPath();
                this.context.moveTo(this.lastPoint.x, this.lastPoint.y);
                this.context.lineTo(next.x, next.y);
                this.context.stroke();
                this.lastPoint = next;
            }
        },

        finish(event) {
            if (event.pointerId !== this.activePointer) return;

            event.preventDefault();
            const pointer = this.activePointer;
            const before = this.strokeStart;
            this.activePointer = null;
            this.strokeStart = null;
            this.lastPoint = null;
            this.canvas.releasePointerCapture?.(pointer);

            const data = this.canvas.toDataURL('image/png');
            const bytes = architectSignatureDataUrlBytes(data);
            if (bytes === null || bytes > maxBytes) {
                this.error = labels.tooLarge;
                this.restore(before, false);

                return;
            }

            this.history.push(before);
            if (this.history.length > MAX_HISTORY) this.history.shift();
            this.hasValue = true;
            this.$wire.set(wireField, data);
            this.status = labels.captured;
        },

        cancel(event) {
            if (event.pointerId !== this.activePointer) return;

            const before = this.strokeStart;
            this.activePointer = null;
            this.strokeStart = null;
            this.lastPoint = null;
            this.restore(before, false);
        },

        undo() {
            if (this.locked || this.history.length === 0) return;

            const previous = this.history.pop();
            this.error = '';
            this.restore(previous, true, labels.undone);
        },

        clear() {
            if (this.locked || !this.hasValue) return;

            this.history.push(this.snapshot());
            if (this.history.length > MAX_HISTORY) this.history.shift();
            this.error = '';
            this.restoreToken++;
            this.paintEmpty();
            this.$wire.set(wireField, null);
            this.status = labels.cleared;
        },

        restore(snapshot, commit, status = '') {
            if (!snapshot) {
                this.paintEmpty();

                return;
            }

            const token = ++this.restoreToken;
            if (!snapshot.hasValue || !snapshot.data) {
                this.paintEmpty();
                if (commit) this.$wire.set(wireField, null);
                this.status = status;

                return;
            }

            const image = new Image();
            image.onload = () => {
                if (token !== this.restoreToken) return;

                this.paintEmpty();
                this.context.drawImage(image, 0, 0);
                this.hasValue = true;
                if (commit) this.$wire.set(wireField, snapshot.data);
                this.status = status;
            };
            image.onerror = () => {
                if (token !== this.restoreToken) return;

                this.paintEmpty();
                this.error = labels.loadFailed;
            };
            image.src = snapshot.data;
        },
    };
}

export function registerArchitectForms(Alpine) {
    installClipboardGuards();

    Alpine.data('architectNumericBounds', architectNumericBounds);
    Alpine.data('architectDateRange', architectDateRange);
    Alpine.data('architectCharCount', architectCharCount);
    Alpine.data('architectFileUpload', architectFileUpload);
    Alpine.data('architectImageCrop', architectImageCrop);
    Alpine.data('architectCameraCapture', architectCameraCapture);
    // One name, two callers: the forms LookupField passes `wireField`; the table's lookup controls (form field,
    // inline cell, filters, import preview) pass `value` and `onChange`.
    Alpine.data('architectCombobox', (config = {}) => ('wireField' in config ? architectCombobox(config) : architectLookupCombobox(config)));
    Alpine.data('architectAutocomplete', architectAutocomplete);
    Alpine.data('architectSearchWithFilters', architectSearchWithFilters);
    Alpine.data('architectTimelineEditor', architectTimelineEditor);
    Alpine.data('architectRepeater', architectRepeater);
    Alpine.data('architectComputed', architectComputed);
    Alpine.data('architectRowRepeater', architectRowRepeater);
    Alpine.data('architectBlockEditor', architectBlockEditor);
    Alpine.data('architectAnnotation', architectAnnotation);
    Alpine.data('architectTagsInput', architectTagsInput);
    Alpine.data('architectKeyValue', architectKeyValue);
    Alpine.data('architectColorPicker', architectColorPicker);
    Alpine.data('architectRichEditor', architectRichEditor);
    Alpine.data('architectPasswordStrength', architectPasswordStrength);
    Alpine.data('architectOtp', architectOtp);
    Alpine.data('architectRanking', architectOrderableList);
    Alpine.data('architectSortableList', architectOrderableList);
    Alpine.data('architectCheckboxTree', architectCheckboxTree);
    Alpine.data('architectDialKnob', architectDialKnob);
    Alpine.data('architectInputMask', architectInputMask);
    Alpine.data('architectKanbanBoard', architectKanbanBoard);
    Alpine.data('architectImageComparisonSlider', architectImageComparisonSlider);
    Alpine.data('architectGradientEditor', architectGradientEditor);
    Alpine.data('architectSignaturePad', architectSignaturePad);
    Alpine.data('architectEntityPicker', architectEntityPicker);
    Alpine.data('architectRelationshipPicker', architectRelationshipPicker);
    Alpine.data('architectTemplateEditor', architectTemplateEditor);
    Alpine.data('architectMentionEditor', architectMentionEditor);
    Alpine.data('architectQueryBuilder', architectQueryBuilder);
    Alpine.data('architectRulesWorkflowBuilder', architectRulesWorkflowBuilder);
    Alpine.data('architectSchemaDrivenObjectEditor', architectSchemaDrivenObjectEditor);
    Alpine.data('architectNodeGraphEditor', architectNodeGraphEditor);
    Alpine.data('architectDataMapping', architectDataMapping);
    Alpine.data('architectCronScheduleBuilder', architectCronScheduleBuilder);
}
