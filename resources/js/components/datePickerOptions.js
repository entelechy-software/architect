/**
 * Options every Architect flatpickr instance spreads into its config:
 *
 * - disableMobile: on touch devices flatpickr would swap the field for a native date input it adds itself. That input
 *   has tabindex="1", no id (so the field's label points at a hidden input) and none of the field's aria-describedby,
 *   aria-required or aria-invalid; and Livewire removes it on the next re-render, leaving a plain text box. Using
 *   flatpickr's own calendar everywhere keeps the field's own input, which keeps its label, hint, error and suffix.
 * - inside a <dialog>, the options from datePickerDialogOptions().
 *
 * @param {Element|null|undefined} input  The element flatpickr is attached to.
 * @returns {object}  Options to spread into the flatpickr config.
 */
export function datePickerOptions(input) {
    return { disableMobile: true, ...datePickerDialogOptions(input) };
}

/**
 * flatpickr options that keep the calendar usable inside a <dialog>.
 *
 * A dialog opened with showModal() sits in the browser's top layer, above the
 * rest of the document whatever its z-index. flatpickr appends its calendar to
 * <body> by default, so inside a modal the calendar opens behind it. These
 * options append the calendar to the dialog instead and position it relative
 * to the dialog (its containing block), opening above the field when there's
 * no room below and keeping it inside the dialog horizontally. They follow the
 * field while the dialog's content scrolls.
 *
 * Outside a dialog this returns {}, so flatpickr behaves as it always has.
 *
 * @param {Element|null|undefined} input  The element flatpickr is attached to.
 * @returns {object}  Options to spread into the flatpickr config.
 */
export function datePickerDialogOptions(input) {
    const dialog = input?.closest?.('dialog');
    if (!dialog) return {};

    let onScroll = null;

    return {
        appendTo: dialog,
        position: (self, customElement) => {
            const calendar = self.calendarContainer;
            const field = (customElement || self._positionElement || self._input).getBoundingClientRect();
            const box = dialog.getBoundingClientRect();
            // Offsets are from the dialog's padding box; getBoundingClientRect() includes its border.
            const originTop = box.top + dialog.clientTop;
            const originLeft = box.left + dialog.clientLeft;
            const height = calendar.offsetHeight;
            const width = calendar.offsetWidth;

            const below = field.bottom + height + 4 <= Math.min(window.innerHeight, box.bottom)
                || field.top - height - 2 < Math.max(0, box.top);
            const top = below ? field.bottom + 2 : field.top - height - 2;
            const maxLeft = Math.max(0, dialog.clientWidth - width);
            const left = Math.min(Math.max(0, field.left - originLeft + dialog.scrollLeft), maxLeft + dialog.scrollLeft);

            calendar.style.top = `${top - originTop + dialog.scrollTop}px`;
            calendar.style.left = `${left}px`;
            calendar.style.right = 'auto';
            calendar.classList.toggle('arrowTop', below);
            calendar.classList.toggle('arrowBottom', !below);

            if (!onScroll) {
                onScroll = (event) => {
                    if (self.isOpen && !calendar.contains(event.target)) self._positionCalendar();
                };
                dialog.addEventListener('scroll', onScroll, { capture: true, passive: true });
            }
        },
        onDestroy: () => {
            if (onScroll) dialog.removeEventListener('scroll', onScroll, { capture: true });
            onScroll = null;
        },
    };
}
