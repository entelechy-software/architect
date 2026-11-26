/**
 * Scrollspy: marks the link of the section being read as the reader scrolls, and scrolls to a section from its link
 * with room left for a sticky header.
 *
 * Used by NavigatorBuilder::scrollspy() and <x-architect::scrollspy>. It works on any links inside its element whose
 * href is a #fragment naming an element on the page (inside `target` when given); other links are left alone. The
 * active link gets `data-scrollspy-active="true"` and `aria-current="location"`.
 */

/**
 * Which section is current. A section counts once its top has reached the reading line (`offset` below the top of
 * the scrolling area); the latest such section wins. Before the first one gets there the first is current, and at the
 * very bottom the last is, since a short last section can never reach the line. Pure, so it is testable without a DOM.
 *
 * @param {Array<{id: string, top: number}>} sections  `top` is the section's distance from the top of the scrolling area.
 * @param {number} offset
 * @param {{atBottom?: boolean}} options
 * @returns {string|null}
 */
export function architectScrollspyPick(sections, offset, { atBottom = false } = {}) {
    if (sections.length === 0) return null;
    if (atBottom) return sections[sections.length - 1].id;

    let current = null;
    sections.forEach((section) => {
        if (section.top <= offset + 1 && (current === null || section.top >= current.top)) current = section;
    });

    return (current ?? sections[0]).id;
}

const prefersReducedMotion = () => typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const isScrollable = (el) => {
    if (!el || typeof getComputedStyle !== 'function') return false;
    const overflowY = getComputedStyle(el).overflowY;

    return (overflowY === 'auto' || overflowY === 'scroll') && el.scrollHeight > el.clientHeight;
};

/**
 * @param {Object}      options
 * @param {string|null} options.target    CSS selector of the element that holds the sections. When it scrolls itself
 *                                         (overflow auto/scroll) it is the scrolling area; otherwise the page is.
 * @param {number}      options.offset    Pixels between the top of the scrolling area and the reading line, for a sticky header.
 * @param {string}      options.selector  Which links to watch.
 */
export function architectScrollspy({ target = null, offset = 0, selector = 'a[href^="#"]' } = {}) {
    return {
        links: [],
        active: null,
        scroller: null,
        locked: false,
        lockTimer: null,
        frame: null,
        intersection: null,
        mutation: null,
        cleanups: [],

        init() {
            this.scroller = this.scrollingArea();
            this.refresh();

            const onScroll = () => this.schedule();
            const scrollTarget = this.scroller ?? window;
            scrollTarget.addEventListener('scroll', onScroll, { passive: true });
            window.addEventListener('resize', onScroll, { passive: true });
            this.$root.addEventListener('click', (event) => this.onClick(event));
            this.cleanups.push(() => scrollTarget.removeEventListener('scroll', onScroll), () => window.removeEventListener('resize', onScroll));

            if (typeof IntersectionObserver !== 'undefined') {
                this.intersection = new IntersectionObserver(() => this.schedule(), {
                    root: this.scroller,
                    rootMargin: `-${Math.max(0, offset)}px 0px 0px 0px`,
                    threshold: [0, 1],
                });
                this.observeSections();
            }

            // Links can be added or replaced later (a Livewire re-render, a TOC built by script) and a re-render can
            // strip the attributes set here, so re-read the links and re-apply the active one whenever they change.
            if (typeof MutationObserver !== 'undefined') {
                this.mutation = new MutationObserver(() => {
                    this.refresh();
                    this.update();
                });
                this.mutation.observe(this.$root, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-scrollspy-active', 'aria-current', 'href'] });
            }

            this.update();
        },

        scrollingArea() {
            const container = target ? document.querySelector(target) : null;

            return isScrollable(container) ? container : null;
        },

        /** The element a link points at, when it exists and lies inside `target`. */
        sectionFor(link) {
            const id = this.idFor(link);
            if (!id) return null;

            const section = document.getElementById(id);
            const scope = target ? document.querySelector(target) : null;

            return section && (!target || (scope && scope.contains(section) && scope !== section)) ? section : null;
        },

        idFor(link) {
            const hash = link.getAttribute('href') ?? '';
            if (hash.length < 2 || hash[0] !== '#') return '';

            try {
                return decodeURIComponent(hash.slice(1));
            } catch {
                return hash.slice(1);
            }
        },

        refresh() {
            this.links = [...this.$root.querySelectorAll(selector)]
                .map((el) => ({ el, id: this.idFor(el), section: this.sectionFor(el) }))
                .filter((link) => link.section !== null);
            this.observeSections();
        },

        observeSections() {
            if (!this.intersection) return;
            this.intersection.disconnect();
            new Set(this.links.map((link) => link.section)).forEach((section) => this.intersection.observe(section));
        },

        schedule() {
            if (this.frame !== null) return;
            this.frame = requestAnimationFrame(() => {
                this.frame = null;
                this.update();
            });
        },

        /** Work out the current section from where the page is scrolled to. */
        update() {
            if (this.locked) return;

            const area = this.scroller;
            const areaTop = area ? area.getBoundingClientRect().top : 0;
            const scrollTop = area ? area.scrollTop : (window.scrollY ?? 0);
            const height = area ? area.clientHeight : window.innerHeight;
            const scrollHeight = area ? area.scrollHeight : document.documentElement.scrollHeight;
            const scrollable = scrollHeight > height + 2;

            const sections = [];
            const seen = new Set();
            this.links.forEach((link) => {
                if (seen.has(link.id)) return;
                seen.add(link.id);
                sections.push({ id: link.id, top: link.section.getBoundingClientRect().top - areaTop });
            });
            sections.sort((a, b) => (a.top === b.top ? 0 : a.top - b.top));
            // The last section in the document, not merely the lowest link.
            const atBottom = scrollable && scrollTop + height >= scrollHeight - 2;

            this.activate(architectScrollspyPick(sections, offset, { atBottom }));
        },

        activate(id) {
            this.active = id;
            this.links.forEach((link) => {
                const on = id !== null && link.id === id;
                if ((link.el.getAttribute('data-scrollspy-active') === 'true') !== on) {
                    if (on) link.el.setAttribute('data-scrollspy-active', 'true');
                    else link.el.removeAttribute('data-scrollspy-active');
                }
                if ((link.el.getAttribute('aria-current') === 'location') !== on) {
                    if (on) link.el.setAttribute('aria-current', 'location');
                    else link.el.removeAttribute('aria-current');
                }
            });
        },

        onClick(event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            const el = event.target.closest?.(selector);
            const link = el ? this.links.find((l) => l.el === el) : null;
            if (!link) return;

            event.preventDefault();
            this.goTo(link);
        },

        /** Scroll to the link's section, leaving `offset` clear above it, and move keyboard focus there. */
        goTo(link) {
            const area = this.scroller;
            const areaTop = area ? area.getBoundingClientRect().top : 0;
            const current = area ? area.scrollTop : window.scrollY;
            const top = Math.max(0, current + link.section.getBoundingClientRect().top - areaTop - offset);

            // Hold the highlight on the clicked section while the page travels, instead of flicking through the ones it passes.
            this.locked = true;
            this.activate(link.id);
            clearTimeout(this.lockTimer);
            const release = () => {
                this.locked = false;
                this.update();
            };
            this.lockTimer = setTimeout(release, prefersReducedMotion() ? 50 : 900);

            (area ?? window).scrollTo({ top, behavior: prefersReducedMotion() ? 'instant' : 'smooth' });

            if (typeof history !== 'undefined' && history.replaceState) {
                history.replaceState(null, '', `#${encodeURIComponent(link.id)}`);
            }

            // Keyboard and screen-reader users continue reading from the section, not from the link they pressed.
            if (!link.section.hasAttribute('tabindex')) link.section.setAttribute('tabindex', '-1');
            link.section.focus({ preventScroll: true });
        },

        destroy() {
            clearTimeout(this.lockTimer);
            if (this.frame !== null) cancelAnimationFrame(this.frame);
            this.intersection?.disconnect();
            this.mutation?.disconnect();
            this.cleanups.splice(0).forEach((remove) => remove());
        },
    };
}

export function registerArchitectScrollspy(Alpine) {
    Alpine.data('architectScrollspy', architectScrollspy);
}
