/**
 * Navigation menu: a site's top-level navigation where some items open a panel of links.
 *
 * Used by <x-architect::navigation-menu>. This is the ARIA "disclosure navigation" pattern, not an application menu: a
 * top-level item is a button with aria-expanded that shows a panel of ordinary links, and Tab moves through the links as
 * usual. Left/Right (following text direction) move between top-level items, Down opens a panel and focuses its first link,
 * Escape closes it and returns focus to its button, and leaving the navigation or clicking outside closes it. Hover opens a
 * panel after a short delay for pointer users.
 */

import { architectFocusWhenReady } from './architectFocus.js';

/**
 * Where an arrow, Home or End key moves focus among `count` top-level items. Pure.
 *
 * @returns {number|null}
 */
export function architectNavigationMenuMove(key, index, count, rtl = false) {
    if (count === 0) return null;
    if (key === 'Home') return 0;
    if (key === 'End') return count - 1;
    if (key === (rtl ? 'ArrowLeft' : 'ArrowRight')) return (index + 1) % count;
    if (key === (rtl ? 'ArrowRight' : 'ArrowLeft')) return (index - 1 + count) % count;

    return null;
}

export function architectNavigationMenu({ hoverDelay = 150 } = {}) {
    let root = null;
    let timer = null;
    let openedByHover = null;

    const triggers = () => Array.from(root.querySelectorAll('[data-nav-trigger]'));
    const buttons = () => Array.from(root.querySelectorAll('[data-nav-item]'));

    return {
        openIndex: null,

        init() {
            root = this.$root;
        },

        isOpen(index) {
            return this.openIndex === index;
        },

        toggle(index) {
            clearTimeout(timer);
            // Clicking a trigger the pointer has just opened by hovering confirms it rather than closing it.
            if (this.openIndex === index && openedByHover === index) openedByHover = null;
            else this.openIndex = this.openIndex === index ? null : index;
        },

        close(returnFocus = false) {
            clearTimeout(timer);
            const index = this.openIndex;
            this.openIndex = null;
            openedByHover = null;
            if (returnFocus && index !== null) triggers().find((trigger) => Number(trigger.dataset.navTrigger) === index)?.focus();
        },

        hoverIn(index) {
            clearTimeout(timer);
            timer = setTimeout(() => {
                openedByHover = this.openIndex === index ? openedByHover : index;
                this.openIndex = index;
            }, hoverDelay);
        },

        hoverOut() {
            clearTimeout(timer);
            timer = setTimeout(() => {
                this.openIndex = null;
                openedByHover = null;
            }, hoverDelay * 2);
        },

        // Moving the pointer into the panel keeps it open.
        keepOpen() {
            clearTimeout(timer);
        },

        triggerKey(event, index) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.openIndex = index;
                openedByHover = null;
                this.$nextTick(() => architectFocusWhenReady(() => root.querySelector(`[data-nav-panel="${index}"] a`)));
            } else if (event.key === 'Escape' && this.openIndex !== null) {
                event.preventDefault();
                this.close(true);
            }
        },

        rowKey(event) {
            const items = buttons();
            const index = items.indexOf(event.target.closest('[data-nav-item]'));
            if (index === -1) return;
            const next = architectNavigationMenuMove(event.key, index, items.length, getComputedStyle(root).direction === 'rtl');
            if (next === null) return;
            event.preventDefault();
            items[next].focus();
        },

        panelKey(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                this.close(true);
            }
        },

        focusout(event) {
            if (this.openIndex !== null && event.relatedTarget && !root.contains(event.relatedTarget)) this.close();
        },

        destroy() {
            clearTimeout(timer);
        },
    };
}

export function registerArchitectNavigationMenu(Alpine) {
    Alpine.data('architectNavigationMenu', architectNavigationMenu);
}
