/**
 * Backs <x-architect::popover> / Elemental\Popover: a native top-layer popover panel anchored to a trigger.
 *
 * The panel uses the browser's popover="manual" API, so it is never clipped by an overflow ancestor and always
 * sits above modals and sticky headers; position, flipping, dismissal and focus are handled here.
 */

const FOCUSABLE = 'button, a[href], input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"]), [role="button"]';

const OPPOSITE = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' };

/**
 * Works out where the panel goes. Pure, so it can be tested without a browser.
 *
 * @param {Object} options
 * @param {{top:number,left:number,right:number,bottom:number,width:number,height:number}} options.trigger  Trigger rect (viewport coordinates).
 * @param {{width:number,height:number}} options.panel
 * @param {{width:number,height:number}} options.viewport
 * @param {string} options.placement  'top' | 'bottom' | 'left' | 'right', optionally '-start' / '-end'.
 * @param {'ltr'|'rtl'} [options.direction] Inline direction for start/end alignment.
 * @param {number} options.offset     Gap between trigger and panel.
 * @param {number} options.margin     Minimum distance kept from the viewport edge.
 * @param {number} options.arrowInset Keeps the arrow this far from the panel's corners.
 * @returns {{x:number,y:number,side:string,placement:string,arrow:number,maxHeight:number|null,maxWidth:number|null}}
 */
export function architectPopoverPosition({ trigger, panel, viewport, placement = 'bottom', direction = 'ltr', offset = 8, margin = 8, arrowInset = 14 }) {
    const [requested, align = 'center'] = placement.split('-');
    const vertical = (side) => side === 'top' || side === 'bottom';
    const rtl = direction === 'rtl';
    const room = {
        top: trigger.top - margin,
        bottom: viewport.height - trigger.bottom - margin,
        left: trigger.left - margin,
        right: viewport.width - trigger.right - margin,
    };
    const needed = (side) => (vertical(side) ? panel.height : panel.width) + offset;

    // Flip to the opposite side only when the requested one is too tight and the other has more room.
    const side = room[requested] < needed(requested) && room[OPPOSITE[requested]] > room[requested] ? OPPOSITE[requested] : requested;

    const clamp = (value, min, max) => Math.max(min, Math.min(value, Math.max(min, max)));
    let x;
    let y;
    let arrow;

    if (vertical(side)) {
        y = side === 'top' ? trigger.top - offset - panel.height : trigger.bottom + offset;
        const start = align === 'start'
            ? (rtl ? trigger.right - panel.width : trigger.left)
            : align === 'end'
                ? (rtl ? trigger.left : trigger.right - panel.width)
                : trigger.left + (trigger.width - panel.width) / 2;
        x = clamp(start, margin, viewport.width - margin - panel.width);
        const arrowFromLeft = trigger.left + trigger.width / 2 - x;
        arrow = clamp(rtl ? panel.width - arrowFromLeft : arrowFromLeft, arrowInset, panel.width - arrowInset);
    } else {
        x = side === 'left' ? trigger.left - offset - panel.width : trigger.right + offset;
        const start = align === 'start' ? trigger.top : align === 'end' ? trigger.bottom - panel.height : trigger.top + (trigger.height - panel.height) / 2;
        y = clamp(start, margin, viewport.height - margin - panel.height);
        arrow = clamp(trigger.top + trigger.height / 2 - y, arrowInset, panel.height - arrowInset);
    }

    return {
        x,
        y,
        side,
        placement: align === 'center' ? side : `${side}-${align}`,
        arrow,
        maxHeight: vertical(side) ? Math.max(120, room[side] - offset) : Math.max(120, viewport.height - margin * 2),
        maxWidth: vertical(side) ? null : Math.max(120, room[side] - offset),
    };
}

const supportsPopover = () => typeof HTMLElement !== 'undefined' && typeof HTMLElement.prototype.showPopover === 'function';

/**
 * @param {Object}  options
 * @param {string}  options.id
 * @param {string}  options.name
 * @param {string}  options.placement
 * @param {string}  options.openOn           'click' | 'hover'
 * @param {boolean} options.dismissOutside
 * @param {boolean} options.dismissEscape
 * @param {number}  options.offset
 */
export function architectPopover({ id, name, placement = 'bottom', openOn = 'click', dismissOutside = true, dismissEscape = true, offset = 8, tooltip = false }) {
    return {
        open: false,
        anchor: null,
        panel: null,
        native: true,
        hoverTimer: null,
        frame: null,
        listeners: [],
        docListeners: [],
        pointerWasOpen: null,

        init() {
            this.panel = this.$refs.panel;
            this.native = supportsPopover();

            if (!this.native) {
                this.panel.removeAttribute('popover');
                this.panel.hidden = true;
            }

            // A custom trigger slot holds the real control; use it as the anchor.
            const slot = this.$refs.trigger;
            this.anchor = slot.matches(FOCUSABLE) ? slot : (slot.querySelector(FOCUSABLE) ?? slot);

            if (!this.anchor.matches(FOCUSABLE)) {
                this.anchor.setAttribute('tabindex', '0');
                this.anchor.setAttribute('role', 'button');
            }

            if (tooltip) {
                const descriptions = (this.anchor.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
                if (!descriptions.includes(id)) descriptions.push(id);
                this.anchor.setAttribute('aria-describedby', descriptions.join(' '));
                this.listen(this.anchor, 'pointerdown', () => { this.pointerWasOpen = this.open; });
            } else {
                this.anchor.setAttribute('aria-haspopup', 'dialog');
                this.anchor.setAttribute('aria-expanded', 'false');
                this.anchor.setAttribute('aria-controls', id);
            }

            this.listen(this.anchor, 'click', () => {
                const openedOnFocus = tooltip && this.pointerWasOpen === false && this.open;
                this.pointerWasOpen = null;
                if (!openedOnFocus) this.toggle();
            });
            this.listen(this.anchor, 'keydown', (event) => {
                if (this.anchor.matches('button, a[href], input, select, textarea')) return;
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    this.toggle();
                }
            });

            if (openOn === 'hover') {
                this.listen(this.anchor, 'pointerenter', (event) => event.pointerType !== 'touch' && this.scheduleShow());
                this.listen(this.anchor, 'pointerleave', () => this.scheduleHide());
                this.listen(this.panel, 'pointerenter', () => clearTimeout(this.hoverTimer));
                this.listen(this.panel, 'pointerleave', () => this.scheduleHide());
                this.listen(this.anchor, 'focus', () => this.show(false));
                this.listen(this.root(), 'focusout', (event) => {
                    if (!this.root().contains(event.relatedTarget) && !this.panel.contains(event.relatedTarget)
                        && !(tooltip && (this.anchor.matches(':hover') || this.panel.matches(':hover')))) this.hide();
                });
            }
        },

        root() {
            return this.$root;
        },

        listen(target, type, handler) {
            target.addEventListener(type, handler);
            this.listeners.push(() => target.removeEventListener(type, handler));
        },

        scheduleShow() {
            clearTimeout(this.hoverTimer);
            this.hoverTimer = setTimeout(() => this.show(false), 120);
        },

        scheduleHide() {
            clearTimeout(this.hoverTimer);
            this.hoverTimer = setTimeout(() => {
                if (tooltip && (document.activeElement === this.anchor || this.anchor.matches(':hover') || this.panel.matches(':hover'))) return;
                this.hide();
            }, 180);
        },

        toggle() {
            this.open ? this.hide(true) : this.show(true);
        },

        /**
         * @param {boolean} takeFocus  Move focus into the panel (opened on purpose by click or key).
         */
        show(takeFocus = true) {
            if (this.open) return;

            // One at a time: any other popover that does not contain this one closes.
            window.dispatchEvent(new CustomEvent('architect:popover:opened', { detail: { id, el: this.root() } }));

            if (this.native) this.panel.showPopover();
            else this.panel.hidden = false;

            this.open = true;
            if (!tooltip) this.anchor.setAttribute('aria-expanded', 'true');
            this.position();
            this.watch();

            if (takeFocus && openOn === 'click') this.panel.focus({ preventScroll: true });

            this.root().dispatchEvent(new CustomEvent('architect:popover:shown', { bubbles: true, detail: { name } }));
        },

        /**
         * @param {boolean} returnFocus  Put focus back on the trigger.
         */
        hide(returnFocus = false) {
            clearTimeout(this.hoverTimer);
            if (!this.open) return;

            if (this.native) {
                if (this.panel.matches(':popover-open')) this.panel.hidePopover();
            } else {
                this.panel.hidden = true;
            }

            this.open = false;
            if (!tooltip) this.anchor.setAttribute('aria-expanded', 'false');
            this.unwatch();

            if (returnFocus) this.anchor.focus({ preventScroll: true });

            this.root().dispatchEvent(new CustomEvent('architect:popover:hidden', { bubbles: true, detail: { name } }));
        },

        onOtherOpened(event) {
            const { el } = event.detail ?? {};
            // A popover opened from inside this one's panel is its child: leave this one open.
            if (!this.open || el === this.root() || this.panel.contains(el)) return;
            this.hide();
        },

        position() {
            const rect = this.anchor.getBoundingClientRect();

            // Hidden or detached triggers have no box; nothing sensible to anchor to.
            if (rect.width === 0 && rect.height === 0) {
                this.hide();
                return;
            }

            // Measure the panel at its natural size first, so a previous max-height does not skew the flip.
            this.panel.style.maxHeight = '';
            this.panel.style.maxWidth = '';
            const box = this.panel.getBoundingClientRect();
            const result = architectPopoverPosition({
                trigger: rect,
                panel: { width: box.width, height: box.height },
                viewport: { width: document.documentElement.clientWidth, height: document.documentElement.clientHeight },
                placement,
                direction: getComputedStyle(this.anchor).direction,
                offset,
            });

            this.panel.style.left = `${Math.round(result.x)}px`;
            this.panel.style.top = `${Math.round(result.y)}px`;
            if (result.maxHeight !== null) this.panel.style.maxHeight = `${Math.floor(result.maxHeight)}px`;
            if (result.maxWidth !== null) this.panel.style.maxWidth = `${Math.floor(result.maxWidth)}px`;
            this.panel.dataset.placement = result.placement;
            this.panel.dataset.side = result.side;
            this.panel.style.setProperty('--arch-popover-arrow', `${Math.round(result.arrow)}px`);
        },

        schedulePosition() {
            if (this.frame !== null) return;
            this.frame = requestAnimationFrame(() => {
                this.frame = null;
                if (this.open) this.position();
            });
        },

        watch() {
            const add = (target, type, handler, options) => {
                target.addEventListener(type, handler, options);
                this.docListeners.push(() => target.removeEventListener(type, handler, options));
            };

            add(document, 'pointerdown', (event) => {
                if (!dismissOutside) return;
                const target = event.target;
                if (this.panel.contains(target) || this.anchor.contains(target) || this.root().contains(target)) return;
                this.hide();
            }, true);

            add(document, 'keydown', (event) => {
                if (event.key !== 'Escape' || !dismissEscape) return;
                // Escape closes this popover only, not whatever (a modal, say) it was opened from.
                event.preventDefault();
                event.stopPropagation();
                this.hide(true);
            }, true);

            add(window, 'resize', () => this.schedulePosition());
            add(window, 'scroll', () => this.schedulePosition(), true);
        },

        unwatch() {
            this.docListeners.splice(0).forEach((remove) => remove());
            if (this.frame !== null) cancelAnimationFrame(this.frame);
            this.frame = null;
        },

        destroy() {
            this.hide();
            this.unwatch();
            clearTimeout(this.hoverTimer);
            this.listeners.splice(0).forEach((remove) => remove());
        },
    };
}

export function registerArchitectPopover(Alpine) {
    Alpine.data('architectPopover', architectPopover);
}
