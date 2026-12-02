export function architectDialog(manageFocus = false) {
    return {
        open: false,
        previousFocus: null,
        generation: 0,

        init() {
            this.$watch('open', (open) => {
                if (!open && !this.open) this.restoreFocus();
            });
        },

        show() {
            if (this.open) return;
            if (!manageFocus) {
                this.open = true;
                return;
            }
            if (!this.previousFocus || (!this.$refs.dialog.contains(document.activeElement) && document.activeElement !== document.body)) {
                this.previousFocus = document.activeElement;
            }
            this.open = true;
            const generation = ++this.generation;
            this.$nextTick(() => {
                if (this.open && generation === this.generation) this.$refs.dialog.focus();
            });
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
            if (this.open) this.restoreFocus();
        },
    };
}

export function registerArchitectDialog(Alpine) {
    Alpine.data('architectDialog', architectDialog);
}
