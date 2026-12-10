export function architectDialog(manageFocus = false, modal = false) {
    return {
        open: false,
        active: false,
        previousFocus: null,
        activationFocus: null,
        generation: 0,

        init() {
            this.$watch('open', (open) => {
                if (!open && !this.open) {
                    this.finishClose();
                } else if (open && this.open && modal && !this.$refs.dialog.open) {
                    this.active = true;
                    if (!this.previousFocus) this.previousFocus = document.activeElement;
                    this.activate();
                } else if (open && this.open) {
                    this.active = true;
                }
            });
        },

        show(event = null) {
            if (this.open) {
                this.active = true;
                return;
            }
            if (!manageFocus && !modal) {
                this.open = true;
                this.active = true;
                return;
            }
            const eventTarget = event?.target;
            const focusTarget = eventTarget?.isConnected && typeof eventTarget.focus === 'function'
                ? eventTarget
                : document.activeElement;
            if (!this.previousFocus || (!this.$refs.dialog.contains(focusTarget) && focusTarget !== document.body)) {
                this.previousFocus = focusTarget;
            }
            this.open = true;
            this.active = true;
            this.activate();
        },

        activate() {
            const generation = ++this.generation;
            this.$nextTick(() => {
                if (!this.open || generation !== this.generation || !this.$refs.dialog) return;
                if (modal) {
                    if (this.activationFocus === null) this.activationFocus = document.activeElement;
                    if (!this.$refs.dialog.open) this.$refs.dialog.showModal();
                    const focus = () => {
                        if (!this.open || generation !== this.generation) return;
                        if (this.$refs.dialog.contains?.(document.activeElement)) return;
                        const target = this.$refs.dialog.querySelector?.('[autofocus]')
                            ?? this.$refs.dialog.querySelector?.('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')
                            ?? this.$refs.dialog;
                        target.focus?.({ preventScroll: true });
                    };
                    if (typeof requestAnimationFrame === 'function') requestAnimationFrame(focus);
                    else focus();
                } else {
                    this.$refs.dialog.focus();
                }
            });
        },

        backdrop(event) {
            if (event.target !== this.$refs.dialog) return;
            const rect = this.$refs.dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) {
                this.open = false;
            }
        },

        close() {
            this.open = false;
            this.finishClose();
        },

        finishClose() {
            if (!this.active) return;
            this.active = false;
            const dialog = this.$refs.dialog;
            const descendants = dialog?.querySelectorAll('[data-architect-dialog]') ?? [];
            Array.from(descendants).reverse().forEach((root) => root.dispatchEvent(new CustomEvent('architect:dialog:ancestor-close')));
            if (modal && dialog?.open) dialog.close();
            this.restoreFocus();
        },

        restoreFocus() {
            ++this.generation;
            const target = this.previousFocus;
            const activationFocus = this.activationFocus;
            this.previousFocus = null;
            this.activationFocus = null;
            const dialog = this.$refs.dialog;
            if (target?.isConnected && (
                dialog?.contains?.(document.activeElement)
                || document.activeElement === document.body
                || document.activeElement === activationFocus
                || (!dialog && document.activeElement?.isConnected === false)
            )) {
                target.focus();
            }
        },

        destroy() {
            if (this.active) {
                this.finishClose();
            }
        },
    };
}

export function registerArchitectDialog(Alpine) {
    Alpine.data('architectDialog', architectDialog);
}
