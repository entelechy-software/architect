import { expect, type Page } from '@playwright/test';

/*
 * Geometry checks the eye catches and assertions usually do not:
 *
 *  - collision: two visible controls whose boxes intersect (neither inside the other);
 *  - occluded:  at a control's centre, document.elementFromPoint() finds something other than the control, a child of
 *               it, or its label: another layer (a z-index mistake, a sticky header, a backdrop) sits on top;
 *  - overflow:  text cut off by its box (scrollWidth > clientWidth where overflow is hidden or clipped);
 *  - target:    a control smaller than 24×24 CSS px whose 24 px circle meets another control's (WCAG 2.2, 2.5.8).
 *
 * Only what is on screen is checked: elementFromPoint() sees the viewport, not the page beyond it, and a control scrolled
 * out of a scrolling box (a wide table on a phone) is reachable by scrolling, so it is left out too. While a modal dialog
 * is open only the dialog is checked, since the page behind it is covered on purpose; and a control covered by an open
 * popup (a listbox, a menu, a toast) is covered on purpose too, so it is left out of the collision and cover checks.
 */

export type LayoutIssueKind = 'collision' | 'occluded' | 'overflow' | 'target';

export interface LayoutIssue {
    kind: LayoutIssueKind;
    element: string;
    other?: string;
    detail: string;
}

export interface KnownIssue {
    kind: LayoutIssueKind;
    /** CSS selector the reported element matches. */
    selector: string;
    /** Why it is allowed, with a pointer to where it is tracked. */
    reason: string;
}

export interface LayoutOptions {
    /** Limit the check to this element and what is inside it. */
    within?: string;
    known?: KnownIssue[];
}

const POPUPS = '[role="listbox"]:not(.arch-dual-listbox__list), [role="menu"], .arch-dropdown-menu, .arch-combobox-dropdown, [popover], .arch-toast-container';

const INTERACTIVE = [
    'a[href]', 'button', 'input:not([type="hidden"])', 'select', 'textarea', 'summary',
    '[role="button"]', '[role="switch"]', '[role="checkbox"]', '[role="radio"]', '[role="combobox"]', '[role="option"]',
    '[role="tab"]', '[role="menuitem"]', '[role="link"]', '[tabindex]:not([tabindex="-1"])', '[contenteditable="true"]',
].join(',');

export async function inspectLayout(page: Page, options: LayoutOptions = {}): Promise<LayoutIssue[]> {
    return page.evaluate(
        ({ selector, popups, within, known }) => {
            const modals = [...document.querySelectorAll('[aria-modal="true"]')].filter((el) => el.getClientRects().length > 0);
            const root: ParentNode = within ? document.querySelector(within) ?? document : (modals.at(-1) ?? document);
            const viewport = { width: window.innerWidth, height: window.innerHeight };

            const describe = (el: Element): string => {
                const id = el.id ? `#${el.id}` : '';
                const cls = [...el.classList].slice(0, 3).map((c) => `.${c}`).join('');
                const name = el.getAttribute('aria-label') ?? el.getAttribute('title') ?? (el.textContent ?? '').trim().replace(/\s+/g, ' ');
                return `${el.tagName.toLowerCase()}${id}${cls}${name ? ` "${name.slice(0, 40)}"` : ''}`;
            };

            const isRendered = (el: Element): boolean => {
                if (el.closest('[inert], [aria-hidden="true"]')) return false;
                for (let node: Element | null = el; node; node = node.parentElement) {
                    const style = getComputedStyle(node);
                    if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0) return false;
                }
                const rect = el.getBoundingClientRect();
                return rect.width > 1 && rect.height > 1;
            };

            /** Visually hidden on purpose (the sr-only pattern, or a native input drawn by a sibling). */
            const isVisuallyHidden = (el: Element): boolean => {
                const style = getComputedStyle(el);
                return (style.clip !== 'auto' && style.clip !== '' && style.position === 'absolute')
                    || style.clipPath === 'inset(50%)'
                    || Number(style.opacity) === 0;
            };

            const onScreen = (rect: DOMRect): boolean =>
                rect.bottom > 0 && rect.right > 0 && rect.top < viewport.height && rect.left < viewport.width;

            /** Scrolled out of a scrolling ancestor (a wide table on a phone): reachable by scrolling, so not checked. */
            const scrolledOut = (el: Element): boolean => {
                const rect = el.getBoundingClientRect();
                const x = rect.left + rect.width / 2;
                const y = rect.top + rect.height / 2;
                for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
                    const style = getComputedStyle(node);
                    if (!/(auto|scroll)/.test(style.overflowX + style.overflowY)) continue;
                    const box = node.getBoundingClientRect();
                    if (x < box.left || x > box.right || y < box.top || y > box.bottom) return true;
                }
                return false;
            };

            const controls = [...root.querySelectorAll(selector)]
                .filter((el) => isRendered(el) && !isVisuallyHidden(el) && !(el as HTMLInputElement).disabled)
                .filter((el) => onScreen(el.getBoundingClientRect()) && !scrolledOut(el));

            const issues: { kind: string; element: string; other?: string; detail: string; el: Element }[] = [];

            // A control and the control that holds it (a chip in a combobox, a button in a summary) are one target.
            const related = (a: Element, b: Element) => a.contains(b) || b.contains(a);
            const sameLabel = (a: Element, b: Element) => {
                const labels = (el: Element) => [...((el as HTMLInputElement).labels ?? [])];
                return labels(a).some((label) => label === b || label.contains(b)) || labels(b).some((label) => label === a || label.contains(a));
            };

            const rects = controls.map((el) => el.getBoundingClientRect());

            // What is drawn at each control's centre, and whether an open popup put it there.
            const hits = controls.map((el, i) => {
                const rect = rects[i];
                const x = rect.left + rect.width / 2;
                const y = rect.top + rect.height / 2;
                if (x < 0 || y < 0 || x >= viewport.width || y >= viewport.height) return null;
                return document.elementFromPoint(x, y);
            });
            const underPopup = controls.map((el, i) => {
                const popup = hits[i]?.closest(popups);
                return popup !== null && popup !== undefined && !popup.contains(el);
            });

            // Collisions: boxes that intersect by more than a pixel each way.
            for (let i = 0; i < controls.length; i++) {
                for (let j = i + 1; j < controls.length; j++) {
                    if (related(controls[i], controls[j]) || sameLabel(controls[i], controls[j])) continue;
                    if (underPopup[i] || underPopup[j]) continue;
                    const a = rects[i];
                    const b = rects[j];
                    const x = Math.min(a.right, b.right) - Math.max(a.left, b.left);
                    const y = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
                    if (x > 1 && y > 1) {
                        issues.push({
                            kind: 'collision', el: controls[i], element: describe(controls[i]), other: describe(controls[j]),
                            detail: `boxes overlap by ${Math.round(x)}×${Math.round(y)} px`,
                        });
                    }
                }
            }

            // Occlusion: the topmost element at the centre must be the control, inside it, or its label.
            controls.forEach((el, i) => {
                const hit = hits[i];
                if (!hit || el === hit || el.contains(hit) || underPopup[i]) return;
                const labels = [...((el as HTMLInputElement).labels ?? [])];
                if (labels.some((label) => label === hit || label.contains(hit))) return;
                // A control whose own pointer-events are off passes clicks to the element it decorates.
                if (hit.contains(el) && getComputedStyle(el).pointerEvents === 'none') return;
                const rect = rects[i];
                issues.push({
                    kind: 'occluded', el, element: describe(el), other: describe(hit),
                    detail: `covered at (${Math.round(rect.left + rect.width / 2)}, ${Math.round(rect.top + rect.height / 2)})`,
                });
            });

            // Overflow: text cut off by a box that hides its overflow.
            for (const el of root.querySelectorAll<HTMLElement>('body *')) {
                if (!isRendered(el) || !onScreen(el.getBoundingClientRect())) continue;
                const style = getComputedStyle(el);
                if (!['hidden', 'clip'].includes(style.overflowX) && style.textOverflow !== 'ellipsis') continue;
                const hasText = [...el.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && (node.textContent ?? '').trim() !== '');
                if (!hasText) continue;
                if (el.scrollWidth > el.clientWidth + 1) {
                    issues.push({ kind: 'overflow', el, element: describe(el), detail: `text is ${el.scrollWidth} px wide in a ${el.clientWidth} px box` });
                }
            }

            // Target size: under 24×24 is allowed only when its 24 px circle is clear of every other control's.
            controls.forEach((el, i) => {
                const rect = rects[i];
                if (rect.width >= 24 && rect.height >= 24) return;
                // Links in running text are exempt.
                if (el.tagName === 'A' && getComputedStyle(el).display === 'inline' && el.parentElement && /^(P|LI|SPAN|TD|DD)$/.test(el.parentElement.tagName)) return;
                const cx = rect.left + rect.width / 2;
                const cy = rect.top + rect.height / 2;
                if (underPopup[i]) return;
                const crowded = controls.some((other, j) => {
                    if (j === i || underPopup[j] || related(el, other) || sameLabel(el, other)) return false;
                    const o = rects[j];
                    const ox = o.left + o.width / 2;
                    const oy = o.top + o.height / 2;
                    const otherSmall = o.width < 24 || o.height < 24;
                    // Distance from this centre to the other target (its circle if it is small too, its box if not).
                    if (otherSmall) return Math.hypot(cx - ox, cy - oy) < 24;
                    const dx = Math.max(o.left - cx, 0, cx - o.right);
                    const dy = Math.max(o.top - cy, 0, cy - o.bottom);
                    return Math.hypot(dx, dy) < 12;
                });
                if (crowded) {
                    issues.push({ kind: 'target', el, element: describe(el), detail: `${Math.round(rect.width)}×${Math.round(rect.height)} px, closer than 24 px to another control` });
                }
            });

            return issues
                .filter((issue) => !known.some((k) => k.kind === issue.kind && issue.el.matches(k.selector)))
                .map(({ el: _el, ...issue }) => issue);
        },
        { selector: INTERACTIVE, popups: POPUPS, within: options.within ?? null, known: options.known ?? [] },
    );
}

export async function expectCleanLayout(page: Page, options: LayoutOptions = {}): Promise<void> {
    const issues = await inspectLayout(page, options);
    const report = issues.map((issue) => `${issue.kind}: ${issue.element}${issue.other ? ` / ${issue.other}` : ''} (${issue.detail})`);
    expect(report, 'layout issues').toEqual([]);
}
