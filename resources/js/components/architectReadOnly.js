/**
 * Client-side presentation of Field::readOnly(). The server remains authoritative (it skips validation and
 * reverts submitted values); this only stops ordinary interaction while keeping text values readable.
 */
const TEXT_TYPES = new Set(['', 'text', 'search', 'email', 'url', 'tel', 'password', 'number', 'date', 'datetime-local', 'time', 'month', 'week']);

export function applyReadOnly(root) {
    root.querySelectorAll('input, textarea, select, button, [contenteditable], [tabindex]').forEach((element) => {
        const tag = element.tagName.toLowerCase();
        const type = (element.getAttribute('type') ?? '').toLowerCase();

        if (tag === 'textarea' || (tag === 'input' && TEXT_TYPES.has(type))) {
            element.readOnly = true;
            element.setAttribute('aria-readonly', 'true');
        } else if (tag === 'input' || tag === 'select' || tag === 'button') {
            if (type !== 'hidden') element.disabled = true;
        } else if (element.hasAttribute('contenteditable')) {
            element.setAttribute('contenteditable', 'false');
            element.setAttribute('aria-readonly', 'true');
        } else {
            element.setAttribute('aria-disabled', 'true');
        }
    });
}

export function architectReadOnly() {
    return {
        observer: null,
        init() {
            applyReadOnly(this.$el);
            if (typeof MutationObserver === 'undefined') return;
            this.observer = new MutationObserver(() => applyReadOnly(this.$el));
            this.observer.observe(this.$el, { childList: true, subtree: true });
        },
        destroy() {
            this.observer?.disconnect();
        },
    };
}

export function registerArchitectReadOnly(Alpine) {
    Alpine.data('architectReadOnly', architectReadOnly);
}
