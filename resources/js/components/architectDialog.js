export function architectDialog(manageFocus = false, modal = false) {
    return {
        open: false,
        active: false,
        previousFocus: null,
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

        show() {
            if (this.open) {
                this.active = true;
                return;
            }
            if (!manageFocus && !modal) {
                this.open = true;
                this.active = true;
                return;
            }
            if (!this.previousFocus || (!this.$refs.dialog.contains(document.activeElement) && document.activeElement !== document.body)) {
                this.previousFocus = document.activeElement;
            }
            this.open = true;
            this.active = true;
            this.activate();
        },

        activate() {
            const generation = ++this.generation;
            this.$nextTick(() => {
                if (!this.open || generation !== this.generation) return;
                if (modal) {
                    if (!this.$refs.dialog.open) this.$refs.dialog.showModal();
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
            const descendants = this.$refs.dialog.querySelectorAll('[data-architect-dialog]');
            Array.from(descendants).reverse().forEach((root) => root.dispatchEvent(new CustomEvent('architect:dialog:ancestor-close')));
            if (modal && this.$refs.dialog.open) this.$refs.dialog.close();
            this.restoreFocus();
        },

        restoreFocus() {
            ++this.generation;
            const target = this.previousFocus;
            this.previousFocus = null;
            if (target?.isConnected && (this.$refs.dialog.contains(document.activeElement) || document.activeElement === document.body)) {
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
