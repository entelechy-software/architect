/**
 * Per-breakpoint prop overrides: `<x-architect::button size="sm" size:lg="md">`.
 *
 * The server (StyleProps) turns each `prop:breakpoint` attribute into one JSON attribute on the element,
 * `data-arch-responsive='{"data-size":{"lg":"md"}}'`: the attribute to change, and the value to give it from each breakpoint up.
 * This file applies it. The breakpoints are the same min-widths Tailwind uses, mobile first, and the largest one that matches wins.
 * Below the smallest, the element keeps the value the server rendered.
 */
export const ARCHITECT_BREAKPOINTS = { sm: 640, md: 768, lg: 1024, xl: 1280, '2xl': 1536 };

const ORDER = ['sm', 'md', 'lg', 'xl', '2xl'];

/**
 * The value for the current width: that of the largest matching breakpoint that has one, else `base`.
 *
 * @param {Object<string, string>} byBreakpoint
 * @param {(breakpoint: string) => boolean} matches
 * @param {string|null} base
 */
export function architectResponsiveValue(byBreakpoint, matches, base = null) {
    let value = base;

    ORDER.forEach((breakpoint) => {
        if (Object.prototype.hasOwnProperty.call(byBreakpoint, breakpoint) && matches(breakpoint)) value = byBreakpoint[breakpoint];
    });

    return value;
}

/** Reads an element's configuration, ignoring anything that is not a plain {attribute: {breakpoint: value}} object. */
export function architectResponsiveConfig(el) {
    let parsed;

    try {
        parsed = JSON.parse(el.getAttribute('data-arch-responsive') || '{}');
    } catch {
        return {};
    }

    const config = {};

    if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) return config;

    Object.keys(parsed).forEach((attribute) => {
        if (!/^data-[a-z][a-z0-9-]*$/.test(attribute) || attribute === 'data-arch-responsive') return;

        const map = parsed[attribute];
        if (map === null || typeof map !== 'object' || Array.isArray(map)) return;

        const clean = {};
        ORDER.forEach((breakpoint) => {
            if (typeof map[breakpoint] === 'string') clean[breakpoint] = map[breakpoint];
        });

        if (Object.keys(clean).length) config[attribute] = clean;
    });

    return config;
}

/**
 * Sets each configured attribute for the current width.
 *
 * The server's value is remembered as the base. A Livewire re-render puts that value back; seeing an attribute that is not
 * what was last applied means it is a fresh server value, so it becomes the new base.
 */
export function architectResponsiveApply(el, matches) {
    const state = (el.__archResponsive ||= { applied: {}, base: {} });
    const config = architectResponsiveConfig(el);

    Object.keys(config).forEach((attribute) => {
        const current = el.getAttribute(attribute);

        if (!(attribute in state.applied) || current !== state.applied[attribute]) state.base[attribute] = current;

        const wanted = architectResponsiveValue(config[attribute], matches, state.base[attribute]);

        if (wanted === null) el.removeAttribute(attribute);
        else if (current !== wanted) el.setAttribute(attribute, wanted);

        state.applied[attribute] = wanted;
    });
}

/** Applies every element under `root`. */
export function architectResponsiveApplyAll(root, matches) {
    root.querySelectorAll('[data-arch-responsive]').forEach((el) => architectResponsiveApply(el, matches));
}

let started = false;

export function registerArchitectResponsive() {
    if (started || typeof window === 'undefined' || typeof window.matchMedia !== 'function') return;
    started = true;

    const queries = {};
    ORDER.forEach((breakpoint) => { queries[breakpoint] = window.matchMedia(`(min-width: ${ARCHITECT_BREAKPOINTS[breakpoint]}px)`); });

    const matches = (breakpoint) => queries[breakpoint].matches;
    const run = () => architectResponsiveApplyAll(document, matches);

    ORDER.forEach((breakpoint) => queries[breakpoint].addEventListener('change', run));

    // Elements that arrive later (Livewire, Alpine, your own script) and re-renders that restore the server's value.
    new MutationObserver((mutations) => {
        if (mutations.some((m) => [...m.addedNodes].some((n) => n.nodeType === 1))) run();
    }).observe(document.documentElement, { childList: true, subtree: true });

    window.Livewire?.hook?.('commit', ({ succeed }) => succeed(() => requestAnimationFrame(run)));

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
    else run();
}
