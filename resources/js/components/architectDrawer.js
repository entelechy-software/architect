/**
 * Drawer: a native modal sheet that slides from an edge, can be swiped to a snap point or away, and has keyboard and
 * button alternatives for every gesture.
 *
 * Used by <x-architect::drawer>. Opening, closing, focus containment and focus return come from architectDialog; this
 * adds the gesture. Dragging starts only from the handle and header, so scrolling the content never moves the drawer.
 * `snaps` are the visible fractions of the panel (ascending, ending at 1); the panel is always laid out at full size and
 * moved by `--arch-drawer-offset`.
 */
import { architectDialog } from './architectDialog.js';

/**
 * Where a released drag ends up. Pure, so it is testable without a DOM.
 *
 * @param {{size: number, visible: number, snaps: number[], velocity?: number, dismissible?: boolean}} state
 *   `visible` is how many pixels of the panel are showing at release; `velocity` is px/ms toward closing (negative toward open).
 * @returns {{action: 'snap', index: number}|{action: 'dismiss'}}
 */
export function architectDrawerSettle({ size, visible, snaps, velocity = 0, dismissible = true }) {
    const px = snaps.map((snap) => snap * size);
    // A fling carries the drawer further: project where it would come to rest.
    const projected = visible - velocity * 150;

    if (dismissible && projected < px[0] * 0.5) return { action: 'dismiss' };

    let best = 0;
    px.forEach((value, index) => {
        if (Math.abs(value - projected) < Math.abs(px[best] - projected)) best = index;
    });

    return { action: 'snap', index: best };
}

/** The pixels of the panel showing after dragging `closing` px toward closing from `start` px showing. */
export function architectDrawerVisible(start, closing, size) {
    return Math.min(size, Math.max(0, start - closing));
}

/**
 * Which way (axis and sign) is "closing" for an edge. `rtl` swaps the inline edges.
 *
 * @param {'bottom'|'top'|'start'|'end'} direction
 * @param {boolean} rtl
 * @returns {{axis: 'x'|'y', sign: 1|-1}}
 */
export function architectDrawerAxis(direction, rtl = false) {
    if (direction === 'bottom') return { axis: 'y', sign: 1 };
    if (direction === 'top') return { axis: 'y', sign: -1 };
    const left = (direction === 'start') !== rtl;

    return { axis: 'x', sign: left ? -1 : 1 };
}

export function architectDrawer({ direction = 'bottom', snaps = [1], initial = null, dismissible = true, name = '' } = {}) {
    const base = architectDialog(true, true);
    let root = null;
    let drag = null;

    return {
        ...base,
        snapIndex: Math.min(initial ?? snaps.length - 1, snaps.length - 1),
        dragging: false,

        init() {
            root = this.$root;
            base.init.call(this);
            this.place(snaps[this.snapIndex], false);
            this.$watch('open', (open) => {
                // Each opening starts at the initial snap; the transform is a fraction of the panel, so it needs no measuring.
                if (!open) this.snapIndex = Math.min(initial ?? snaps.length - 1, snaps.length - 1);
                this.place(snaps[this.snapIndex], false);
            });
        },

        size() {
            const rect = this.$refs.dialog.getBoundingClientRect();

            return direction === 'bottom' || direction === 'top' ? rect.height : rect.width;
        },

        axis() {
            return architectDrawerAxis(direction, getComputedStyle(root).direction === 'rtl');
        },

        // Shows `fraction` (0 to 1) of the panel; the stylesheet turns it into a transform toward the edge it came from.
        place(fraction, animate) {
            const dialog = this.$refs.dialog;
            dialog.style.setProperty('--arch-drawer-visible', String(Math.round(fraction * 1000) / 1000));
            dialog.dataset.animate = animate ? 'true' : 'false';
        },

        apply(animate = true) {
            this.place(snaps[this.snapIndex], animate);
            this.$dispatch('architect:drawer:snap', { name, index: this.snapIndex, fraction: snaps[this.snapIndex] });
        },

        coordinate(event) {
            return this.axis().axis === 'y' ? event.clientY : event.clientX;
        },

        startDrag(event) {
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            if (event.target.closest('button, a, input, select, textarea')) return;
            const size = this.size();
            drag = { size, start: this.coordinate(event), visible: size * snaps[this.snapIndex], samples: [{ at: performance.now(), closing: 0 }], id: event.pointerId };
            this.dragging = true;
            event.currentTarget.setPointerCapture?.(event.pointerId);
            this.place(drag.visible / size, false);
        },

        moveDrag(event) {
            if (!drag || event.pointerId !== drag.id) return;
            const closing = (this.coordinate(event) - drag.start) * this.axis().sign;
            drag.samples.push({ at: performance.now(), closing });
            if (drag.samples.length > 6) drag.samples.shift();
            this.place(architectDrawerVisible(drag.visible, closing, drag.size) / drag.size, false);
        },

        endDrag(event) {
            if (!drag || event.pointerId !== drag.id) return;
            const closing = (this.coordinate(event) - drag.start) * this.axis().sign;
            const first = drag.samples[0];
            const last = drag.samples[drag.samples.length - 1];
            const velocity = last.at > first.at ? (last.closing - first.closing) / (last.at - first.at) : 0;
            const visible = architectDrawerVisible(drag.visible, closing, drag.size);
            const { size } = drag;
            drag = null;
            this.dragging = false;

            const result = architectDrawerSettle({ size, visible, snaps, velocity, dismissible });
            if (result.action === 'dismiss') {
                this.open = false;
                return;
            }
            this.snapIndex = result.index;
            this.apply();
        },

        // The non-gesture way to change size: arrows toward the open direction grow, toward the edge shrink.
        handleKey(event) {
            if (snaps.length < 2) return;
            const { axis, sign } = this.axis();
            const toward = (axis === 'y' ? ['ArrowUp', 'ArrowDown'] : ['ArrowLeft', 'ArrowRight']);
            // Closing is `sign` along the axis; the arrow pointing that way shrinks the drawer.
            const shrinkKey = axis === 'y' ? (sign === 1 ? 'ArrowDown' : 'ArrowUp') : (sign === 1 ? 'ArrowRight' : 'ArrowLeft');
            let next = null;
            if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = snaps.length - 1;
            else if (toward.includes(event.key)) next = this.snapIndex + (event.key === shrinkKey ? -1 : 1);
            if (next === null) return;
            event.preventDefault();
            this.snapIndex = Math.max(0, Math.min(snaps.length - 1, next));
            this.apply();
        },

        valueText() {
            return `${Math.round(snaps[this.snapIndex] * 100)}%`;
        },
    };
}

export function registerArchitectDrawer(Alpine) {
    Alpine.data('architectDrawer', architectDrawer);
}
