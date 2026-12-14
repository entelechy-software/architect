/**
 * Date picker: a button that shows the chosen date or range and opens an <x-architect::date-calendar> in a popup.
 *
 * Used by <x-architect::date-picker>. The calendar owns the value, the hidden inputs and the keyboard grid; this adds the
 * popup: it opens on the button, focuses the calendar's day, closes on Escape (returning focus), on an outside click or
 * when focus leaves, and after a single date or a complete range is chosen.
 */

/** The text for the button. Pure apart from Intl. */
export function architectDatePickerText(value, mode, locale, placeholder, selectedCount = ':count') {
    const format = (iso) => new Intl.DateTimeFormat(locale, { calendar: 'gregory', timeZone: 'UTC', dateStyle: 'medium' }).format(new Date(`${iso}T00:00:00Z`));
    if (mode === 'single') return value ? format(value) : placeholder;
    if (mode === 'multiple') {
        const list = Array.isArray(value) ? value : [];
        if (list.length === 0) return placeholder;

        return list.length <= 2 ? list.map(format).join(', ') : selectedCount.replace(':count', String(list.length));
    }
    if (!value?.start) return placeholder;

    return value.end ? `${format(value.start)} – ${format(value.end)}` : `${format(value.start)} –`;
}

export function architectDatePicker({ value = null, mode = 'single', locale = undefined, placeholder = '', selectedCount = ':count' } = {}) {
    let root = null;
    locale = locale ?? undefined;

    return {
        open: false,
        value,
        text: '',

        init() {
            root = this.$root;
            this.text = architectDatePickerText(this.value, mode, locale, placeholder, selectedCount);
        },

        toggle() {
            if (this.open) this.close();
            else this.show();
        },

        show() {
            this.open = true;
            // The calendar renders its grid on init; wait a frame so the day exists and can take focus.
            this.$nextTick(() => requestAnimationFrame(() => root.querySelector('.arch-date-calendar__day[tabindex="0"]')?.focus()));
        },

        close(returnFocus = true) {
            this.open = false;
            if (returnFocus) this.$refs.trigger.focus();
        },

        changed(event) {
            this.value = event.detail.value;
            this.text = architectDatePickerText(this.value, mode, locale, placeholder, selectedCount);
            this.$dispatch('architect:date-picker:change', { name: event.detail.name, mode, value: this.value });
            if (mode === 'single' || (mode === 'range' && this.value?.end)) this.close();
        },

        focusout(event) {
            if (this.open && event.relatedTarget && !root.contains(event.relatedTarget)) this.close(false);
        },
    };
}

export function registerArchitectDatePicker(Alpine) {
    Alpine.data('architectDatePicker', architectDatePicker);
}
