/**
 * Menu and menubar: an action menu with submenus, following the ARIA menu button / menubar patterns.
 *
 * Used by <x-architect::menu> and <x-architect::menubar>. The markup is server-rendered (role="menu" lists of role="menuitem"
 * controls, submenus nested in their parent item's list item); this module opens and closes it and moves focus.
 * Arrow keys move among items (wrapping), Home and End jump, typing a letter jumps to the next item starting with it, the
 * inline arrow opens a submenu and the opposite one closes it (both follow text direction), Escape closes one level
 * and returns focus, and Tab leaves and closes.
 */

import { architectFocusWhenReady } from './architectFocus.js';

/**
 * Where a key moves focus in a list of `count` items. Pure.
 *
 * @returns {number|null} the new index, or null when the key does not move focus
 */
export function architectMenuMove(key, index, count) {
    if (count === 0) return null;
    if (key === 'Home') return 0;
    if (key === 'End') return count - 1;
    if (key === 'ArrowDown') return index < 0 ? 0 : (index + 1) % count;
    if (key === 'ArrowUp') return index < 0 ? count - 1 : (index - 1 + count) % count;

    return null;
}

/**
 * The next item whose label starts with what was typed, searching after the current one and wrapping. Typing the same
 * letter repeatedly cycles through items starting with it. Pure.
 *
 * @param {string[]} labels
 * @param {number} current  index of the focused item, or -1
 * @param {string} typed    the typed buffer
 * @returns {number} the index, or -1
 */
export function architectMenuTypeahead(labels, current, typed) {
    const text = typed.toLowerCase();
    if (text === '' || labels.length === 0) return -1;
    const repeated = text.length > 1 && [...text].every((character) => character === text[0]);
    const needle = repeated ? text[0] : text;
    const start = text.length === 1 || repeated ? current + 1 : Math.max(current, 0);

    for (let step = 0; step < labels.length; step++) {
        const index = (start + step) % labels.length;
        if (labels[index].toLowerCase().startsWith(needle)) return index;
    }

    return -1;
}

const ITEM = '[role="menuitem"], [role="menuitemcheckbox"], [role="menuitemradio"]';
const isRtl = (element) => getComputedStyle(element).direction === 'rtl';
const CHILD_ITEM = ITEM.split(', ').map((selector) => `:scope > ${selector}`).join(', ');
const enabledItems = (menu) => Array.from(menu.children)
    .map((li) => li.querySelector(CHILD_ITEM))
    .filter((item) => item && item.getAttribute('aria-disabled') !== 'true');

export function architectMenu({ name = '', bar = false } = {}) {
    let root = null;
    let typed = '';
    let typedTimer = null;
    let hoverTimer = null;

    return {
        open: false,

        init() {
            root = this.$root;
        },

        menu(element) {
            return element.closest('[role="menu"]');
        },

        isSub(menu) {
            return menu !== this.$refs.list;
        },

        openMenu(focus = 'first') {
            this.open = true;
            this.$nextTick(() => {
                this.fit(this.$refs.list);
                if (focus === 'first') architectFocusWhenReady(() => enabledItems(this.$refs.list)[0]);
                else if (focus === 'last') architectFocusWhenReady(() => enabledItems(this.$refs.list).at(-1));
            });
        },

        closeMenu(returnFocus = true) {
            this.closeSubmenus(this.$refs.list);
            this.open = false;
            if (returnFocus) this.$refs.trigger?.focus();
        },

        toggle() {
            if (this.open) this.closeMenu(false);
            else this.openMenu(null);
        },

        // A submenu that would run off the inline end opens toward the start instead.
        fit(menu) {
            menu.removeAttribute('data-flip');
            const rect = menu.getBoundingClientRect();
            if (rect.right > window.innerWidth - 4 || rect.left < 4) menu.setAttribute('data-flip', 'true');
        },

        submenuOf(item) {
            return item.parentElement.querySelector(':scope > [role="menu"]');
        },

        openSub(item, focus = false) {
            const sub = this.submenuOf(item);
            if (!sub) return;
            this.closeSiblingSubs(item);
            sub.hidden = false;
            item.setAttribute('aria-expanded', 'true');
            this.fit(sub);
            if (focus) architectFocusWhenReady(() => enabledItems(sub)[0]);
        },

        closeSub(item) {
            const sub = this.submenuOf(item);
            if (!sub) return;
            this.closeSubmenus(sub);
            sub.hidden = true;
            item.setAttribute('aria-expanded', 'false');
        },

        closeSiblingSubs(item) {
            Array.from(item.closest('[role="menu"]').children).forEach((li) => {
                const trigger = li.querySelector(':scope > [aria-haspopup="menu"]');
                if (trigger && trigger !== item) this.closeSub(trigger);
            });
        },

        closeSubmenus(menu) {
            menu.querySelectorAll('[aria-haspopup="menu"]').forEach((trigger) => this.closeSub(trigger));
        },

        triggerKey(event) {
            if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                this.openMenu('first');
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.openMenu('last');
            }
        },

        key(event) {
            const item = event.target.closest(ITEM);
            const menu = this.menu(event.target);
            if (!item || !menu) return;
            const items = enabledItems(menu);
            const index = items.indexOf(item);
            const rtl = isRtl(root);
            const into = rtl ? 'ArrowLeft' : 'ArrowRight';
            const out = rtl ? 'ArrowRight' : 'ArrowLeft';

            const move = architectMenuMove(event.key, index, items.length);
            if (move !== null) {
                event.preventDefault();
                items[move].focus();
            } else if (event.key === into && item.getAttribute('aria-haspopup') === 'menu') {
                event.preventDefault();
                this.openSub(item, true);
            } else if (event.key === out && this.isSub(menu)) {
                event.preventDefault();
                const parent = menu.parentElement.querySelector(':scope > [aria-haspopup="menu"]');
                this.closeSub(parent);
                parent.focus();
            } else if ((event.key === into || event.key === out) && bar && !this.isSub(menu)) {
                event.preventDefault();
                this.closeMenu(false);
                this.$dispatch('architect:menubar:move', { direction: event.key === into ? 1 : -1 });
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                if (this.isSub(menu)) {
                    const parent = menu.parentElement.querySelector(':scope > [aria-haspopup="menu"]');
                    this.closeSub(parent);
                    parent.focus();
                } else this.closeMenu();
            } else if (event.key === 'Tab') {
                this.closeMenu(false);
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                item.click();
            } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                clearTimeout(typedTimer);
                typed += event.key;
                typedTimer = setTimeout(() => { typed = ''; }, 600);
                const match = architectMenuTypeahead(items.map((entry) => entry.textContent.trim()), index, typed);
                if (match !== -1) items[match].focus();
            }
        },

        activate(event) {
            const item = event.target.closest(ITEM);
            if (!item || item.getAttribute('aria-disabled') === 'true') return;
            if (item.getAttribute('aria-haspopup') === 'menu') {
                event.preventDefault();
                this.openSub(item, false);
                return;
            }
            if (item.getAttribute('role') === 'menuitemcheckbox') {
                item.setAttribute('aria-checked', item.getAttribute('aria-checked') === 'true' ? 'false' : 'true');
            }
            const detail = { name, value: item.dataset.value ?? null, checked: item.hasAttribute('aria-checked') ? item.getAttribute('aria-checked') === 'true' : null };
            this.$dispatch('architect:menu:select', detail);
            if (item.dataset.event) window.dispatchEvent(new CustomEvent(item.dataset.event, { detail }));
            this.closeMenu();
        },

        hoverIn(event) {
            const li = event.target.closest('li');
            const trigger = li?.querySelector(':scope > [aria-haspopup="menu"]');
            clearTimeout(hoverTimer);
            if (trigger) hoverTimer = setTimeout(() => this.openSub(trigger, false), 120);
            else if (li) this.closeSiblingSubs(li.querySelector(CHILD_ITEM) ?? li);
        },

        destroy() {
            clearTimeout(typedTimer);
            clearTimeout(hoverTimer);
        },
    };
}

/** The row of menu buttons of a menubar: one is in the tab order, Left/Right (follows direction) move between them. */
export function architectMenubar() {
    let root = null;

    const triggers = () => Array.from(root.querySelectorAll('[data-menubar-trigger]'));

    return {
        init() {
            root = this.$root;
            this.sync(triggers()[0]);
        },

        sync(active) {
            triggers().forEach((trigger) => trigger.setAttribute('tabindex', trigger === active ? '0' : '-1'));
        },

        key(event) {
            const trigger = event.target.closest('[data-menubar-trigger]');
            if (!trigger) return;
            const list = triggers();
            const rtl = isRtl(root);
            let target = null;
            if (event.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) target = list[(list.indexOf(trigger) + 1) % list.length];
            else if (event.key === (rtl ? 'ArrowRight' : 'ArrowLeft')) target = list[(list.indexOf(trigger) - 1 + list.length) % list.length];
            else if (event.key === 'Home') target = list[0];
            else if (event.key === 'End') target = list[list.length - 1];
            if (!target) return;
            event.preventDefault();
            this.sync(target);
            target.focus();
        },

        // A menu asked to move to its neighbour: open that one on its first item.
        move(event) {
            const list = triggers();
            const current = list.findIndex((trigger) => trigger.closest('[data-arch-menu]') === event.target.closest('[data-arch-menu]'));
            const next = list[(current + event.detail.direction + list.length) % list.length];
            this.sync(next);
            next.focus();
            next.closest('[data-arch-menu]').dispatchEvent(new CustomEvent('architect:menu:open', { detail: { focus: 'first' } }));
        },

        focusin(event) {
            const trigger = event.target.closest('[data-menubar-trigger]');
            if (trigger) this.sync(trigger);
        },
    };
}

export function registerArchitectMenu(Alpine) {
    Alpine.data('architectMenu', architectMenu);
    Alpine.data('architectMenubar', architectMenubar);
}
