/**
 * Keeps a fixed quick dock from hiding the page under it.
 *
 * The dock floats over the bottom of the viewport, so without help the last part of the page could never be
 * scrolled clear of it and a focused field could sit behind it. While a dock is on the page this adds a spacer
 * as tall as the dock to the end of the body, and sets --arch-quick-dock-space, which the stylesheet uses as
 * the page's bottom scroll padding so focused and linked-to elements stop above the dock.
 */
const docks = new Map();
let spacer = null;

function reserve(doc) {
    const space = Math.max(0, ...docks.values());
    doc.documentElement.style.setProperty('--arch-quick-dock-space', `${space}px`);

    if (space === 0) {
        spacer?.remove();
        spacer = null;
        doc.documentElement.style.removeProperty('--arch-quick-dock-space');
        return;
    }

    if (spacer === null || !spacer.isConnected) {
        spacer = doc.createElement('div');
        spacer.className = 'arch-quick-dock-spacer';
        spacer.setAttribute('aria-hidden', 'true');
        doc.body.appendChild(spacer);
    }
    spacer.style.height = `${space}px`;
}

/** The room a dock needs: its height plus the gap between it and the bottom of the viewport. */
export function quickDockSpace(rect, viewportHeight) {
    if (!rect || rect.height === 0) return 0;
    return Math.ceil(rect.height + Math.max(0, viewportHeight - rect.bottom));
}

export function architectQuickDock() {
    return {
        observer: null,

        init() {
            const measure = () => {
                docks.set(this.$el, quickDockSpace(this.$el.getBoundingClientRect(), window.innerHeight));
                reserve(document);
            };
            if (typeof ResizeObserver === 'function') {
                this.observer = new ResizeObserver(measure);
                this.observer.observe(this.$el);
            }
            this.onResize = measure;
            window.addEventListener('resize', measure);
            measure();
        },

        destroy() {
            this.observer?.disconnect();
            window.removeEventListener('resize', this.onResize);
            docks.delete(this.$el);
            reserve(document);
        },
    };
}

export function registerArchitectQuickDock(Alpine) {
    Alpine.data('architectQuickDock', architectQuickDock);
}
