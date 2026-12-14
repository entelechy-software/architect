/**
 * Toggle group: a row of buttons that each hold a pressed state, as a single choice or as several.
 *
 * Used by <x-architect::toggle-group>. Each button is a native <button aria-pressed>; the group moves focus with the
 * arrow keys (roving tabindex) and keeps hidden inputs so it posts with a plain form.
 */

/**
 * The value after pressing an item.
 *
 * - single: pressing the pressed item clears it (unless `required`, which keeps one pressed); pressing another replaces it.
 * - multiple: the item is added or removed, keeping the order of `order`; with `required` the last pressed item stays pressed.
 *
 * @param {string|null|string[]} value
 * @param {string} item
 * @param {'single'|'multiple'} type
 * @param {{required?: boolean, order?: string[]}} options
 * @returns {string|null|string[]}
 */
export function architectToggleGroupPress(value, item, type, { required = false, order = [] } = {}) {
    if (type === 'single') {
        if (value === item) return required ? item : null;

        return item;
    }

    const list = Array.isArray(value) ? value : [];
    if (list.includes(item)) return required && list.length === 1 ? list : list.filter((entry) => entry !== item);

    const next = [...list, item];

    return order.length === 0 ? next : order.filter((entry) => next.includes(entry));
}

/**
 * Where an arrow, Home or End key moves focus among the enabled items. Wraps around.
 *
 * @param {string} key
 * @param {number} index  current position in `enabled`
 * @param {number} count
 * @param {boolean} rtl
 * @returns {number|null} the new position, or null when the key does not move focus
 */
export function architectToggleGroupFocus(key, index, count, rtl = false) {
    if (count === 0) return null;
    const forward = rtl ? 'ArrowLeft' : 'ArrowRight';
    const backward = rtl ? 'ArrowRight' : 'ArrowLeft';
    if (key === 'Home') return 0;
    if (key === 'End') return count - 1;
    if (key === forward || key === 'ArrowDown') return (index + 1) % count;
    if (key === backward || key === 'ArrowUp') return (index - 1 + count) % count;

    return null;
}

export function architectToggleGroup({ type = 'single', value = null, required = false, order = [], name = '' } = {}) {
    let root = null;

    return {
        type,
        value,
        init() {
            root = this.$root;
        },

        pressed(item) {
            return this.type === 'single' ? this.value === item : Array.isArray(this.value) && this.value.includes(item);
        },

        press(item) {
            this.value = architectToggleGroupPress(this.value, item, this.type, { required, order });
            this.$dispatch('architect:toggle-group:change', { name, type: this.type, value: this.value });
        },

        // Only one button is in the tab order: the first pressed one, else the first enabled one.
        tabbable(item, first) {
            const pressed = this.type === 'single' ? this.value : (this.value ?? [])[0];

            return pressed === undefined || pressed === null ? first : pressed === item;
        },

        key(event) {
            const buttons = Array.from(root.querySelectorAll('button[data-toggle-item]:not([disabled])'));
            const index = buttons.indexOf(event.target.closest('button'));
            if (index === -1) return;
            const next = architectToggleGroupFocus(event.key, index, buttons.length, getComputedStyle(root).direction === 'rtl');
            if (next === null) return;
            event.preventDefault();
            buttons[next].focus();
        },

        fields() {
            if (this.type === 'single') return this.value === null || this.value === '' ? [] : [{ name, value: this.value }];

            return (this.value ?? []).map((entry) => ({ name: `${name}[]`, value: entry }));
        },
    };
}

export function registerArchitectToggleGroup(Alpine) {
    Alpine.data('architectToggleGroup', architectToggleGroup);
}
