export function createArchitectGuidePath(options) {
    return {
        steps: options.steps,
        overlay: options.overlay,
        open: false,
        index: 0,
        targetAvailable: null,
        highlightStyle: {},
        panelStyle: {},
        _observer: null,
        _frame: null,
        _onChange: null,

        start() {
            if (this.open) return;
            this.index = 0;
            this.targetAvailable = null;
            this.open = true;
            this._onChange = () => this.schedulePosition();
            window.addEventListener('resize', this._onChange);
            window.addEventListener('scroll', this._onChange, true);
            this._observer = new MutationObserver((mutations) => {
                if (mutations.some((mutation) => !this.$refs.panel.parentElement.contains(mutation.target))) {
                    this.schedulePosition();
                }
            });
            this._observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'style', 'class'] });
            this.showStep();
            this.$nextTick(() => this.$refs.panel.focus());
        },

        showStep() {
            const target = document.getElementById(this.steps[this.index].target);
            if (target && target.getClientRects().length) {
                target.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'instant' });
            }
            this.$nextTick(() => this.schedulePosition());
        },

        schedulePosition() {
            if (!this.open || this._frame !== null) return;
            this._frame = requestAnimationFrame(() => {
                this._frame = null;
                if (this.open) this.position();
            });
        },

        position() {
            const target = document.getElementById(this.steps[this.index].target);
            const available = !!target && target.isConnected && !target.closest('[hidden]')
                && target.getClientRects().length > 0 && getComputedStyle(target).visibility !== 'hidden';
            this.targetAvailable = available;
            const margin = 12;
            const panel = this.$refs.panel;
            const panelWidth = panel.offsetWidth;
            const panelHeight = panel.offsetHeight;
            let left = margin;
            let top = margin;
            if (available) {
                const rect = target.getBoundingClientRect();
                this.highlightStyle = { left: `${rect.left}px`, top: `${rect.top}px`, width: `${rect.width}px`, height: `${rect.height}px` };
                const rtl = getComputedStyle(target).direction === 'rtl';
                const placement = this.steps[this.index].placement ?? 'bottom';
                left = rect.left;
                top = rect.bottom + margin;
                if (placement === 'top') top = rect.top - panelHeight - margin;
                if (placement === 'start') {
                    left = rtl ? rect.right + margin : rect.left - panelWidth - margin;
                    top = rect.top;
                }
                if (placement === 'end') {
                    left = rtl ? rect.left - panelWidth - margin : rect.right + margin;
                    top = rect.top;
                }
            }
            left = Math.max(margin, Math.min(left, window.innerWidth - panelWidth - margin));
            top = Math.max(margin, Math.min(top, window.innerHeight - panelHeight - margin));
            this.panelStyle = { left: `${left}px`, top: `${top}px` };
        },

        previous() {
            if (this.index === 0) return;
            this.index--;
            this.showStep();
            if (this.index === 0) this.$nextTick(() => this.$refs.next.focus());
        },

        next() {
            if (this.index === this.steps.length - 1) {
                this.close('finish');
                return;
            }
            this.index++;
            this.showStep();
        },

        close(reason) {
            if (!this.open) return;
            this.open = false;
            this.cleanup();
            this.$refs.trigger.focus();
            this.$dispatch('architect:guide-path:' + reason, { name: this.$el.dataset.guideName });
        },

        cleanup() {
            this._observer?.disconnect();
            this._observer = null;
            if (this._onChange) {
                window.removeEventListener('resize', this._onChange);
                window.removeEventListener('scroll', this._onChange, true);
                this._onChange = null;
            }
            if (this._frame !== null) cancelAnimationFrame(this._frame);
            this._frame = null;
        },

        destroy() {
            this.open = false;
            this.cleanup();
        },
    };
}

export function registerArchitectGuidePath(Alpine) {
    Alpine.data('architectGuidePath', createArchitectGuidePath);
}
