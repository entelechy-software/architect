/** Only URLs a menu item may send the browser to: relative ones, http(s), mailto and tel. */
export function architectContextMenuSafeHref(href) {
    if (typeof href !== 'string') return null;

    const value = href.trim();
    // eslint-disable-next-line no-control-regex
    if (value === '' || /[\u0000-\u001f]/.test(value)) return null;
    if (/^[a-z][a-z0-9+.-]*:/i.test(value)) return /^(https?|mailto|tel):/i.test(value) ? value : null;

    return value.startsWith('//') ? null : value;
}

/** A label as an item key: lowercased, runs of other characters become a dash. */
export const architectContextMenuKey = (label) => String(label).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

/**
 * Prepares items for one target: gives each a key, drops the ones the target hides, disables the ones it disables or whose
 * href is unsafe, and tidies the dividers (none at the ends, never two in a row).
 *
 * @param {Array<Object>} items
 * @param {{hide?: Array<string>, disable?: Array<string>}} options
 */
export function architectContextMenuItems(items, { hide = [], disable = [] } = {}) {
    const result = [];

    items.forEach((item) => {
        if (item.separator) {
            if (result.length && !result[result.length - 1].separator) result.push({ separator: true });
            return;
        }

        const key = item.key ?? architectContextMenuKey(item.label ?? '');
        if (hide.includes(key)) return;

        const unsafe = item.href !== undefined && architectContextMenuSafeHref(item.href) === null;
        const inert = item.href === undefined && item.event === undefined && item.wire === undefined && typeof item.action !== 'function';
        result.push({ ...item, key, disabled: Boolean(item.disabled) || disable.includes(key) || unsafe || inert });
    });

    if (result.length && result[result.length - 1].separator) result.pop();

    return result;
}

/**
 * Where the menu goes: at the pointer, moved left or up when it would run off the screen, and never past the margin.
 *
 * @returns {{left: number, top: number}}
 */
export function architectContextMenuPosition(x, y, width, height, viewportWidth, viewportHeight, margin = 8) {
    let left = x + width + margin > viewportWidth ? x - width : x;
    let top = y + height + margin > viewportHeight ? y - height : y;

    left = Math.min(Math.max(left, margin), Math.max(margin, viewportWidth - width - margin));
    top = Math.min(Math.max(top, margin), Math.max(margin, viewportHeight - height - margin));

    return { left, top };
}

/**
 * Which item a key moves to. `items` are the prepared items; `current` the focused index (-1 for none). Arrow keys wrap and skip
 * dividers and disabled items; Home and End go to the first and last; a printable character jumps to the next item starting
 * with it. Returns the new index, or null when the key is not a movement.
 */
export function architectContextMenuNext(items, current, key) {
    const enabled = items.flatMap((item, i) => (item.separator || item.disabled ? [] : [i]));
    if (!enabled.length) return null;

    const at = enabled.indexOf(current);

    switch (key) {
        case 'ArrowDown': return enabled[(at + 1) % enabled.length];
        case 'ArrowUp': return at === -1 ? enabled[enabled.length - 1] : enabled[(at - 1 + enabled.length) % enabled.length];
        case 'Home': return enabled[0];
        case 'End': return enabled[enabled.length - 1];
        default: break;
    }

    if (key.length !== 1 || key === ' ') return null;

    const letter = key.toLowerCase();
    for (let step = 1; step <= enabled.length; step++) {
        const candidate = enabled[(Math.max(at, -1) + step + enabled.length) % enabled.length];
        if ((items[candidate].label ?? '').toLowerCase().startsWith(letter)) return candidate;
    }

    return null;
}

const EDITABLE = 'input, textarea, select, [contenteditable=""], [contenteditable="true"]';

const parseList = (value) => (value ? value.split(/\s+/).filter(Boolean) : []);

const parseContext = (value) => {
    try {
        const parsed = JSON.parse(value);

        return parsed !== null && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
};

/**
 * A right-click / long-press / Shift+F10 menu on this element, or on every descendant matching `selector`.
 *
 * Each target may carry `data-context` (JSON handed to the chosen item), `data-context-hide` and `data-context-disable`
 * (space separated item keys). An item does one of: `action(context)` (a function, when the component is written by hand),
 * `href`, `event` (dispatched on window with `{name, key, label, context}`), `wire` (a Livewire method called with the context).
 * `architect:context-menu:select` is dispatched for every choice. Shift + right-click gives the browser's own menu, and text
 * fields keep theirs.
 *
 * With `mirror` (a selector), the items are not given but read, when the menu opens, from the buttons and links inside the target
 * that match it: choosing one clicks it. That is how a table's row actions become its row menu, permissions and all.
 *
 * @param {Object}        options
 * @param {string|null}   options.name
 * @param {Array<Object>} options.items
 * @param {string|null}   options.selector
 * @param {string|null}   options.mirror
 * @param {number}        options.longPress  Milliseconds a finger must stay down; 0 turns it off.
 */
export function architectContextMenu({ name = null, items = [], selector = null, mirror = null, longPress = 450, messages = {} } = {}) {
    return {
        menu: null,
        target: null,
        prepared: [],
        context: {},
        returnFocus: null,
        press: null,
        pressTimer: null,
        openedAt: 0,
        swallowClickUntil: 0,
        cleanup: [],

        init() {
            this.root = this.$el;
            const on = (el, type, fn, options) => {
                el.addEventListener(type, fn, options);
                this.cleanup.push(() => el.removeEventListener(type, fn, options));
            };

            on(this.root, 'contextmenu', (event) => this.onContextMenu(event));
            on(this.root, 'keydown', (event) => this.onTargetKey(event));
            on(this.root, 'click', (event) => this.onClickCapture(event), true);

            if (longPress > 0) {
                on(this.root, 'pointerdown', (event) => this.onPointerDown(event));
                on(this.root, 'pointermove', (event) => this.onPointerMove(event));
                on(this.root, 'pointerup', () => this.cancelPress());
                on(this.root, 'pointercancel', () => this.cancelPress());
            }

            on(window, 'architect:context-menu:opening', (event) => { if (event.detail?.instance !== this) this.close(false); });
        },

        destroy() {
            this.close(false);
            clearTimeout(this.pressTimer);
            this.cleanup.forEach((fn) => fn());
            this.cleanup = [];
        },

        findTarget(node) {
            if (!(node instanceof Element)) return null;
            if (!selector) return this.root;

            const target = node.closest(selector);

            return target && this.root.contains(target) ? target : null;
        },

        onContextMenu(event) {
            const target = this.findTarget(event.target);
            if (!target) return;
            if (event.target.closest?.(EDITABLE)) return;
            if (event.shiftKey && event.button === 2) return;

            // Nothing to show for this target: leave the browser's own menu alone.
            if (!this.itemsFor(target).some((item) => !item.separator)) return;

            event.preventDefault();

            // A long press already opened it; some browsers fire contextmenu a moment later as well.
            if (this.menu && Date.now() - this.openedAt < 1000) return;

            const fromKeyboard = event.button === 0 && event.clientX === 0 && event.clientY === 0;
            this.open(target, event.clientX, event.clientY, fromKeyboard);
        },

        /** Shift+F10 and the Menu key, for browsers that do not turn them into a contextmenu event. */
        onTargetKey(event) {
            if (this.menu) return;
            if (event.key !== 'ContextMenu' && !(event.key === 'F10' && event.shiftKey)) return;

            const target = this.findTarget(event.target);
            if (!target || event.target.closest?.(EDITABLE)) return;

            event.preventDefault();
            this.open(target, 0, 0, true);
        },

        onPointerDown(event) {
            if (event.pointerType === 'mouse' || !event.isPrimary) return;

            const target = this.findTarget(event.target);
            if (!target || event.target.closest?.(EDITABLE)) return;

            this.press = { x: event.clientX, y: event.clientY, target };
            clearTimeout(this.pressTimer);
            this.pressTimer = setTimeout(() => {
                const { x, y, target: pressed } = this.press ?? {};
                if (!pressed) return;

                this.press = null;
                this.swallowClickUntil = Date.now() + 800;
                this.open(pressed, x, y, false);
            }, longPress);
        },

        onPointerMove(event) {
            if (this.press && Math.hypot(event.clientX - this.press.x, event.clientY - this.press.y) > 10) this.cancelPress();
        },

        cancelPress() {
            clearTimeout(this.pressTimer);
            this.press = null;
        },

        /** The tap that ends a long press must not also activate whatever is under the finger. */
        onClickCapture(event) {
            if (Date.now() < this.swallowClickUntil) {
                event.preventDefault();
                event.stopPropagation();
            }
        },

        itemsFor(target) {
            if (mirror) return this.mirrored(target);

            return architectContextMenuItems(items, {
                hide: parseList(target.dataset.contextHide),
                disable: parseList(target.dataset.contextDisable),
            });
        },

        /** The visible, enabled controls of the target's own action area, as menu items. */
        mirrored(target) {
            return Array.from(target.querySelectorAll(`${mirror} button, ${mirror} a[href]`))
                .filter((el) => !el.disabled && el.getAttribute('aria-disabled') !== 'true' && el.getClientRects().length > 0)
                .map((el, i) => {
                    const icon = el.querySelector('i[class]')?.className ?? '';
                    const label = (el.getAttribute('aria-label') || el.getAttribute('title') || el.getAttribute('tooltip') || el.dataset.tooltip || el.textContent || '').replace(/\s+/g, ' ').trim();
                    const danger = /danger|delete|destroy|remove/i.test(`${el.dataset.color ?? ''} ${el.className}`) ? 'danger' : undefined;

                    return { key: `action-${i}`, label: label || `Action ${i + 1}`, icon: icon.replace(/[^A-Za-z0-9 _-]/g, ''), color: danger, action: () => el.click() };
                });
        },

        open(target, x, y, fromKeyboard) {
            this.close(false);

            const prepared = this.itemsFor(target);
            if (!prepared.some((item) => !item.separator)) return;

            window.dispatchEvent(new CustomEvent('architect:context-menu:opening', { detail: { instance: this } }));

            this.target = target;
            this.prepared = prepared;
            this.context = parseContext(target.dataset.context);
            this.returnFocus = document.activeElement instanceof HTMLElement && document.activeElement !== document.body ? document.activeElement : target;
            this.openedAt = Date.now();

            const menu = this.build(prepared);
            document.body.appendChild(menu);
            this.menu = menu;
            this.show(menu);

            const rect = menu.getBoundingClientRect();
            if (fromKeyboard && x === 0 && y === 0) {
                const anchor = target.getBoundingClientRect();
                x = anchor.left + Math.min(anchor.width / 2, 24);
                y = anchor.bottom - Math.min(anchor.height / 2, 8);
            }

            const { left, top } = architectContextMenuPosition(x, y, rect.width, rect.height, window.innerWidth, window.innerHeight);
            menu.style.left = `${left}px`;
            menu.style.top = `${top}px`;

            this.listen();
            const first = architectContextMenuNext(prepared, -1, 'ArrowDown');
            if (first !== null) this.focusItem(first);
        },

        show(menu) {
            if (typeof menu.showPopover === 'function') {
                try {
                    menu.showPopover();
                    return;
                } catch { /* fall through to the fixed-position fallback */ }
            }

            menu.classList.add('arch-context-menu--fallback');
        },

        build(prepared) {
            const menu = document.createElement('div');
            menu.className = 'arch-context-menu';
            menu.setAttribute('role', 'menu');
            menu.setAttribute('popover', 'manual');
            menu.setAttribute('aria-label', name ?? messages.menu ?? 'Context menu');
            menu.tabIndex = -1;

            prepared.forEach((item, index) => {
                if (item.separator) {
                    const rule = document.createElement('div');
                    rule.className = 'arch-context-menu__separator';
                    rule.setAttribute('role', 'separator');
                    menu.appendChild(rule);
                    return;
                }

                const el = document.createElement('button');
                el.type = 'button';
                el.className = 'arch-context-menu__item';
                el.setAttribute('role', 'menuitem');
                el.dataset.index = String(index);
                el.tabIndex = -1;
                if (item.color) el.dataset.color = item.color;
                if (item.disabled) el.setAttribute('aria-disabled', 'true');

                if (item.icon) {
                    const icon = document.createElement('i');
                    icon.className = `arch-context-menu__icon ${String(item.icon).replace(/[^A-Za-z0-9 _-]/g, '')}`;
                    icon.setAttribute('aria-hidden', 'true');
                    el.appendChild(icon);
                }

                const label = document.createElement('span');
                label.className = 'arch-context-menu__label';
                label.textContent = item.label ?? '';
                el.appendChild(label);

                if (item.shortcut) {
                    const shortcut = document.createElement('span');
                    shortcut.className = 'arch-context-menu__shortcut';
                    shortcut.textContent = item.shortcut;
                    el.appendChild(shortcut);
                }

                menu.appendChild(el);
            });

            menu.addEventListener('click', (event) => {
                const el = event.target.closest?.('[role="menuitem"]');
                if (el) this.choose(Number(el.dataset.index), event);
            });
            menu.addEventListener('keydown', (event) => this.onMenuKey(event));
            menu.addEventListener('contextmenu', (event) => event.preventDefault());

            return menu;
        },

        focusItem(index) {
            this.menu?.querySelectorAll('[role="menuitem"]').forEach((el) => {
                const on = Number(el.dataset.index) === index;
                el.tabIndex = on ? 0 : -1;
                if (on) el.focus();
            });
        },

        onMenuKey(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                this.close(true);
                return;
            }

            if (event.key === 'Tab') {
                this.close(true);
                return;
            }

            const focused = Number(event.target.closest?.('[role="menuitem"]')?.dataset.index ?? -1);

            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                if (focused >= 0) this.choose(focused, event);
                return;
            }

            const next = architectContextMenuNext(this.prepared, focused, event.key);
            if (next !== null) {
                event.preventDefault();
                this.focusItem(next);
            }
        },

        choose(index, event) {
            const item = this.prepared[index];
            if (!item || item.separator || item.disabled) return;

            const { target, context } = this;
            this.close(true);

            window.dispatchEvent(new CustomEvent('architect:context-menu:select', { detail: { name, key: item.key, label: item.label, context, target } }));

            if (typeof item.action === 'function') {
                item.action(context, target);
            } else if (item.event) {
                window.dispatchEvent(new CustomEvent(item.event, { detail: { name, key: item.key, label: item.label, context, target } }));
            } else if (item.wire) {
                if (typeof this.$wire?.[item.wire] === 'function') this.$wire[item.wire](context);
                else console.warn(`[architectContextMenu] "${item.wire}" is not a method of the surrounding Livewire component.`);
            } else if (item.href) {
                const href = architectContextMenuSafeHref(item.href);
                if (!href) return;

                if (item.newTab || event?.ctrlKey || event?.metaKey || event?.button === 1) window.open(href, '_blank', 'noopener');
                else window.location.assign(href);
            }
        },

        listen() {
            const closeFromOutside = (event) => { if (!this.menu?.contains(event.target)) this.close(false); };
            const closeAlways = () => this.close(false);
            const closeOnScroll = (event) => { if (!this.menu?.contains(event.target)) this.close(false); };

            document.addEventListener('pointerdown', closeFromOutside, true);
            document.addEventListener('contextmenu', closeFromOutside, true);
            window.addEventListener('blur', closeAlways);
            window.addEventListener('resize', closeAlways);
            document.addEventListener('scroll', closeOnScroll, true);
            document.addEventListener('visibilitychange', closeAlways);

            this.unlisten = () => {
                document.removeEventListener('pointerdown', closeFromOutside, true);
                document.removeEventListener('contextmenu', closeFromOutside, true);
                window.removeEventListener('blur', closeAlways);
                window.removeEventListener('resize', closeAlways);
                document.removeEventListener('scroll', closeOnScroll, true);
                document.removeEventListener('visibilitychange', closeAlways);
            };
        },

        close(restoreFocus) {
            if (!this.menu) return;

            this.unlisten?.();
            this.unlisten = null;
            try { this.menu.hidePopover?.(); } catch { /* not shown as a popover */ }
            this.menu.remove();
            this.menu = null;

            const back = this.returnFocus;
            this.returnFocus = null;
            if (restoreFocus && back?.isConnected) back.focus();
        },
    };
}

export function registerArchitectContextMenu(Alpine) {
    Alpine.data('architectContextMenu', architectContextMenu);
}
