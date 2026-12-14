/**
 * Message scroller: a transcript that keeps the reader's place while it changes.
 *
 * - Follows new content only while the reader is at the live edge; scrolling away (or selecting text) stops it.
 * - Keeps the place when older messages are added above, and when content above the edge changes size.
 * - Counts messages that arrive out of view, offers a way back to the latest, and announces arrivals politely.
 * - Can open on the reader's last message instead of the very bottom.
 *
 * Used by <x-architect::message-scroller>. Messages are elements carrying `data-arch-message` (and `data-from`),
 * as <x-architect::message> renders them. Streaming text growing inside a message does not count as a new message,
 * so it is never announced token by token.
 */

/**
 * Where the scroll position should end up after content changed. Pure, so it is testable without a DOM.
 *
 * When messages were added above, `anchorShift` is how far the message the reader was looking at has moved from where
 * it was (its offset now minus its offset before). Moving by exactly that keeps the reader on the same line whether or
 * not the browser's own scroll anchoring already compensated, which a height difference cannot tell.
 *
 * @param {{
 *   scrollHeight: number, scrollTop: number, clientHeight: number,
 *   following: boolean, prepended: boolean, anchorShift?: number
 * }} state
 * @returns {number}
 */
export function architectMessageScrollerPlan({ scrollHeight, scrollTop, clientHeight, following, prepended, anchorShift = 0 }) {
    if (prepended) return Math.max(0, scrollTop + anchorShift);
    if (following) return Math.max(0, scrollHeight - clientHeight);

    return scrollTop;
}

/**
 * The first message whose bottom is below the top of the viewport: the one the reader is looking at. `tops` are the
 * messages' bottom edges in document order, so a binary search finds it without measuring every message.
 *
 * @param {number} count
 * @param {(index: number) => number} bottomOf  distance of message `index`'s bottom edge below the viewport top
 * @returns {number} the index, or -1 when every message is above the viewport
 */
export function architectMessageScrollerPickAnchor(count, bottomOf) {
    let low = 0;
    let high = count - 1;
    let found = -1;
    while (low <= high) {
        const middle = (low + high) >> 1;
        if (bottomOf(middle) > 0) {
            found = middle;
            high = middle - 1;
        } else {
            low = middle + 1;
        }
    }

    return found;
}

/**
 * Whether the reader is at the live edge.
 *
 * @param {{scrollHeight: number, scrollTop: number, clientHeight: number}} metrics
 * @param {number} threshold  pixels from the bottom that still count as at the edge
 */
export function architectMessageScrollerAtEdge({ scrollHeight, scrollTop, clientHeight }, threshold) {
    return scrollHeight - scrollTop - clientHeight <= threshold;
}

const prefersReducedMotion = () => typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function architectMessageScroller({ threshold = 48, start = 'latest', announceDelay = 800, newMessages = '', newMessage = '' } = {}) {
    return {
        following: true,
        atLatest: true,
        unread: 0,
        announcement: '',
        anchor: null,
        firstMessage: null,
        lastMessage: null,
        count: 0,
        mutation: null,
        resize: null,
        announceTimer: null,
        jumping: false,
        nearTopArmed: true,
        cleanups: [],

        init() {
            const viewport = this.$refs.viewport;
            const content = this.$refs.content;

            this.snapshot();
            this.$nextTick(() => this.openAt());

            this.mutation = new MutationObserver(() => this.contentChanged());
            this.mutation.observe(content, { childList: true, subtree: true, characterData: true });

            if (typeof ResizeObserver === 'function') {
                this.resize = new ResizeObserver(() => this.contentChanged());
                this.resize.observe(content);
            }

            // Selecting text is a signal the reader is reading: hold still until the selection is gone.
            const onSelection = () => {
                const selection = document.getSelection();
                if (selection && !selection.isCollapsed && content.contains(selection.anchorNode)) {
                    this.following = false;
                }
            };
            document.addEventListener('selectionchange', onSelection);
            this.cleanups.push(() => document.removeEventListener('selectionchange', onSelection));
        },

        messages() {
            return Array.from(this.$refs.content.querySelectorAll('[data-arch-message]'));
        },

        snapshot() {
            const messages = this.messages();
            this.firstMessage = messages[0] ?? null;
            this.lastMessage = messages[messages.length - 1] ?? null;
            this.count = messages.length;
        },

        openAt() {
            const viewport = this.$refs.viewport;
            if (start === 'last-user') {
                const users = this.messages().filter((message) => message.dataset.from === 'user');
                const target = users[users.length - 1];
                if (target) {
                    viewport.scrollTop = target.offsetTop - viewport.offsetTop;
                    this.onScroll();
                    return;
                }
            }
            viewport.scrollTop = viewport.scrollHeight;
            this.onScroll();
        },

        // Remembers the message the reader is looking at and where it sits, so added history can be compensated exactly.
        recordAnchor() {
            const viewport = this.$refs.viewport;
            const messages = this.messages();
            const viewportTop = viewport.getBoundingClientRect().top;
            const index = architectMessageScrollerPickAnchor(messages.length, (i) => messages[i].getBoundingClientRect().bottom - viewportTop);
            this.anchor = index === -1 ? null : { element: messages[index], offset: messages[index].getBoundingClientRect().top - viewportTop };
        },

        onScroll() {
            const viewport = this.$refs.viewport;
            this.recordAnchor();
            const metrics = { scrollHeight: viewport.scrollHeight, scrollTop: viewport.scrollTop, clientHeight: viewport.clientHeight };
            this.atLatest = architectMessageScrollerAtEdge(metrics, threshold);
            // A smooth jump passes through positions away from the edge; it must not cancel the follow it is restoring.
            if (this.jumping && this.atLatest) this.jumping = false;
            this.following = this.atLatest || this.jumping;
            if (this.atLatest) this.unread = 0;

            if (viewport.scrollTop <= threshold) {
                // One request per arrival of older messages, so a slow load is not asked for again on every scroll event.
                if (this.nearTopArmed) {
                    this.nearTopArmed = false;
                    this.$dispatch('architect:message-scroller:near-top');
                }
            } else {
                this.nearTopArmed = true;
            }
        },

        contentChanged() {
            const viewport = this.$refs.viewport;
            const messages = this.messages();
            const first = messages[0] ?? null;
            const last = messages[messages.length - 1] ?? null;
            const prepended = this.firstMessage !== null && first !== this.firstMessage && messages.includes(this.firstMessage);
            const appended = last !== this.lastMessage && (this.lastMessage === null || messages.includes(this.lastMessage));

            let anchorShift = 0;
            if (prepended && this.anchor?.element.isConnected) {
                anchorShift = this.anchor.element.getBoundingClientRect().top - viewport.getBoundingClientRect().top - this.anchor.offset;
            }

            const top = architectMessageScrollerPlan({
                scrollHeight: viewport.scrollHeight,
                scrollTop: viewport.scrollTop,
                clientHeight: viewport.clientHeight,
                following: this.following,
                prepended,
                anchorShift,
            });
            if (top !== viewport.scrollTop) viewport.scrollTop = top;

            if (appended && !this.following) {
                this.unread += Math.max(1, messages.length - this.count);
                this.announce();
            }
            if (prepended) this.nearTopArmed = true;

            this.recordAnchor();
            this.firstMessage = first;
            this.lastMessage = last;
            this.count = messages.length;
            this.atLatest = architectMessageScrollerAtEdge({ scrollHeight: viewport.scrollHeight, scrollTop: viewport.scrollTop, clientHeight: viewport.clientHeight }, threshold);
        },

        // Arrivals are batched, so a burst of messages is one announcement.
        announce() {
            clearTimeout(this.announceTimer);
            this.announceTimer = setTimeout(() => {
                this.announcement = this.unread === 1 ? newMessage : newMessages.replace(':count', String(this.unread));
            }, announceDelay);
        },

        jumpToLatest() {
            const viewport = this.$refs.viewport;
            this.following = true;
            this.jumping = true;
            this.unread = 0;
            this.announcement = '';
            viewport.scrollTo({ top: viewport.scrollHeight, behavior: prefersReducedMotion() ? 'instant' : 'smooth' });
            viewport.focus({ preventScroll: true });
        },

        destroy() {
            clearTimeout(this.announceTimer);
            this.mutation?.disconnect();
            this.resize?.disconnect();
            this.cleanups.splice(0).forEach((remove) => remove());
        },
    };
}

export function registerArchitectMessageScroller(Alpine) {
    Alpine.data('architectMessageScroller', architectMessageScroller);
}
