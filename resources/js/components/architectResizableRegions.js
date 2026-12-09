export function createArchitectResizableRegions(options) {
    return {
        panes: options.panes,
        sizes: options.panes.map(pane => pane.size),
        expanded: options.panes.map(pane => pane.size),
        orientation: options.orientation,
        ready: false,
        error: '',
        dragging: null,

        init() {
            if (options.persist) {
                let saved;
                try {
                    saved = window.localStorage.getItem('architect:regions:' + options.name);
                } catch (error) {
                    this.error = options.messages.storage;
                }
                if (saved !== null && saved !== undefined) {
                    let state;
                    try {
                        state = JSON.parse(saved);
                    } catch (error) {
                        this.error = options.messages.invalid;
                    }
                    if (state !== undefined) {
                        if (this.validState(state)) this.sizes = state.sizes;
                        else this.error = options.messages.invalid;
                    }
                }
            }
            this.ready = true;
        },

        validState(state) {
            if (!state || state.version !== 1 || !Array.isArray(state.keys) || !Array.isArray(state.sizes)
                || state.keys.length !== this.panes.length || state.sizes.length !== this.panes.length) return false;
            let total = 0;
            for (let i = 0; i < this.panes.length; i++) {
                const pane = this.panes[i];
                const size = state.sizes[i];
                if (state.keys[i] !== pane.key || typeof size !== 'number' || !Number.isFinite(size)
                    || !(size === 0 && pane.collapsible) && (size < pane.min || size > pane.max)) return false;
                total += size;
            }
            return Math.abs(total - 100) < 0.001;
        },

        save() {
            if (!options.persist) return;
            try {
                window.localStorage.setItem('architect:regions:' + options.name, JSON.stringify({
                    version: 1, keys: this.panes.map(pane => pane.key), sizes: this.sizes,
                }));
                this.error = '';
            } catch (error) {
                this.error = options.messages.storage;
            }
        },

        limits(index) {
            const first = this.sizes[index];
            const second = this.sizes[index + 1];
            if (first === 0 || second === 0) return { min: Math.round(first), max: Math.round(first) };
            const total = first + second;
            return {
                min: Math.max(this.panes[index].min, total - this.panes[index + 1].max),
                max: Math.min(this.panes[index].max, total - this.panes[index + 1].min),
            };
        },

        resize(index, desired, save = true) {
            const first = this.sizes[index];
            const second = this.sizes[index + 1];
            if (first === 0 || second === 0) {
                this.error = options.messages.resize;
                return;
            }
            const { min, max } = this.limits(index);
            const value = Math.round(Math.max(min, Math.min(max, desired)) * 1000000) / 1000000;
            this.sizes[index] = value;
            this.sizes[index + 1] = Math.round((first + second - value) * 1000000) / 1000000;
            if (this.error === options.messages.resize) this.error = '';
            if (save && value !== first) this.save();
        },

        key(event, index) {
            const horizontal = this.orientation === 'horizontal';
            const rtl = horizontal && getComputedStyle(this.$refs.track).direction === 'rtl';
            const direction = horizontal
                ? (event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0) * (rtl ? -1 : 1)
                : event.key === 'ArrowDown' ? 1 : event.key === 'ArrowUp' ? -1 : 0;
            if (event.key === 'Enter' && this.panes[index].collapsible) {
                event.preventDefault();
                this.toggle(index);
            } else if (direction || event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                const bounds = this.limits(index);
                const value = event.key === 'Home' ? bounds.min : event.key === 'End' ? bounds.max
                    : this.sizes[index] + direction * (event.shiftKey ? 10 : 1);
                this.resize(index, value);
            }
        },

        startDrag(event, index) {
            if (event.button !== 0 || this.dragging) return;
            const rect = this.$refs.track.getBoundingClientRect();
            const horizontal = this.orientation === 'horizontal';
            const extent = horizontal ? rect.width : rect.height;
            const handles = [...this.$refs.track.querySelectorAll('.arch-resizable-regions__divider')];
            const available = extent - handles.reduce((sum, handle) => {
                const bounds = handle.getBoundingClientRect();
                return sum + (horizontal ? bounds.width : bounds.height);
            }, 0);
            if (available <= 0 || this.sizes[index] === 0 || this.sizes[index + 1] === 0) {
                this.error = options.messages.resize;
                return;
            }
            try {
                event.currentTarget.setPointerCapture(event.pointerId);
            } catch (error) {
                this.error = options.messages.resize;
                return;
            }
            event.preventDefault();
            this.dragging = {
                index, pointerId: event.pointerId, initial: this.sizes[index], available,
                coordinate: horizontal ? event.clientX : event.clientY,
                sign: horizontal && getComputedStyle(this.$refs.track).direction === 'rtl' ? -1 : 1,
            };
        },

        drag(event) {
            if (!this.dragging || event.pointerId !== this.dragging.pointerId) return;
            const coordinate = this.orientation === 'horizontal' ? event.clientX : event.clientY;
            this.resize(this.dragging.index, this.dragging.initial
                + this.dragging.sign * (coordinate - this.dragging.coordinate) * 100 / this.dragging.available, false);
        },

        endDrag(event) {
            if (!this.dragging || event.pointerId !== this.dragging.pointerId) return;
            const changed = this.sizes[this.dragging.index] !== this.dragging.initial;
            this.dragging = null;
            if (changed) this.save();
        },

        toggle(index) {
            if (!this.panes[index].collapsible) return;
            const other = index === this.panes.length - 1 ? index - 1 : index + 1;
            const pane = this.panes[index];
            const neighbor = this.panes[other];
            const total = Math.round((this.sizes[index] + this.sizes[other]) * 1000000) / 1000000;
            if (this.sizes[index] > 0) {
                if (this.sizes[other] === 0 || total > neighbor.max) {
                    this.error = options.messages.resize;
                    return;
                }
                this.expanded[index] = this.sizes[index];
                this.sizes[index] = 0;
                this.sizes[other] = total;
            } else {
                const min = Math.max(pane.min, total - neighbor.max);
                const max = Math.min(pane.max, total - neighbor.min);
                if (this.sizes[other] === 0 || min > max) {
                    this.error = options.messages.resize;
                    return;
                }
                this.sizes[index] = Math.max(min, Math.min(max, this.expanded[index]));
                this.sizes[other] = Math.round((total - this.sizes[index]) * 1000000) / 1000000;
            }
            if (this.error === options.messages.resize) this.error = '';
            this.save();
        },

        reset() {
            this.sizes = this.panes.map(pane => pane.size);
            this.expanded = [...this.sizes];
            if (this.error === options.messages.resize) this.error = '';
            this.save();
        },
    };
}

export function registerArchitectResizableRegions(Alpine) {
    Alpine.data('architectResizableRegions', createArchitectResizableRegions);
}
