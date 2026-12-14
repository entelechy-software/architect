/**
 * Moves focus to an element that has only just been shown.
 *
 * An element revealed by Alpine's x-show may still be display:none when a $nextTick callback runs in some engines (WebKit), so a
 * single focus() call silently does nothing. This looks the element up again and retries on the next few frames until focus
 * has actually landed or the attempts run out. `resolve` returns the element (or null/undefined while it does not exist yet).
 *
 * @param {() => HTMLElement|null|undefined} resolve
 * @param {number} attempts  frames to try after the first immediate attempt
 */
export function architectFocusWhenReady(resolve, attempts = 8) {
    const frame = typeof requestAnimationFrame === 'function' ? requestAnimationFrame : (callback) => setTimeout(callback, 16);
    const attempt = (left) => {
        const element = resolve();
        if (element) {
            element.focus();
            if (typeof document === 'undefined' || document.activeElement === element) return;
        }
        if (left > 0) frame(() => attempt(left - 1));
    };

    attempt(attempts);
}
