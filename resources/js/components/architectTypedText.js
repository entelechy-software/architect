/**
 * Typewriter text: <x-architect::typed-text :strings="[...]">.
 *
 * The animation is a small state machine, kept free of the DOM and of timers so it can be tested: `architectTypedTextStep`
 * takes the state and the options and returns the next state and how long to wait before the step after it. The Alpine
 * component only runs that on a timer, and shows the visible part of the current string.
 */

/** Splits a string into what a person sees as characters, so an emoji or an accented letter is never cut in half. */
export function architectTypedTextCharacters(text) {
    if (typeof Intl !== 'undefined' && typeof Intl.Segmenter === 'function') {
        return Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(text), (part) => part.segment);
    }

    return Array.from(text);
}

export function architectTypedTextInitialState() {
    return { index: 0, length: 0, phase: 'typing' };
}

/**
 * One step: what to show next, and how long to wait before the next step.
 *
 * Phases: typing (one character at a time), holding (the whole string stays for `pause` ms), deleting (one character at a
 * time), and done (a string that is not looping has been typed and stays). After the last string a looping animation goes
 * back to the first.
 *
 * @param {{index: number, length: number, phase: string}} state
 * @param {{counts: number[], loop: boolean, typeSpeed: number, deleteSpeed: number, pause: number, gap: number}} options counts are the character counts of each string
 * @returns {{state: {index: number, length: number, phase: string}, delay: number|null}} delay is null when the animation has finished
 */
export function architectTypedTextStep(state, options) {
    const { counts, loop, typeSpeed, deleteSpeed, pause, gap } = options;
    const total = counts[state.index] ?? 0;

    if (state.phase === 'done') return { state, delay: null };

    if (state.phase === 'typing') {
        const length = Math.min(state.length + 1, total);

        if (length < total) return { state: { ...state, length }, delay: typeSpeed };

        const last = state.index === counts.length - 1;

        // Not looping: the last string is typed and stays. With strings still to come it is held, then deleted.
        if (last && !loop) return { state: { ...state, length, phase: 'done' }, delay: null };

        return { state: { ...state, length, phase: 'holding' }, delay: pause };
    }

    if (state.phase === 'holding') return { state: { ...state, phase: 'deleting' }, delay: deleteSpeed };

    // deleting
    const length = Math.max(state.length - 1, 0);

    if (length > 0) return { state: { ...state, length }, delay: deleteSpeed };

    return { state: { index: (state.index + 1) % counts.length, length: 0, phase: 'typing' }, delay: gap };
}

/** Everything the animation shows is text, so a string is never trusted as markup: it is only ever assigned with x-text. */
export function architectTypedText(config) {
    const strings = Array.isArray(config.strings) ? config.strings.filter((s) => typeof s === 'string' && s !== '') : [];
    const characters = strings.map(architectTypedTextCharacters);

    return {
        shown: strings[0] ?? '',
        _state: architectTypedTextInitialState(),
        _timer: null,
        _visible: true,
        _reduced: false,
        _started: false,
        _stalled: false,
        _observer: null,
        _media: null,
        _onMedia: null,
        _onVisibility: null,

        init() {
            if (!strings.length) return;

            this._media = typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
            this._reduced = Boolean(this._media?.matches);

            // Reduced motion: the first string, still. The same if the setting is switched on while the page is open.
            this._onMedia = () => {
                this._reduced = Boolean(this._media?.matches);
                if (this._reduced) this.stop(true);
                else this.begin();
            };
            this._media?.addEventListener?.('change', this._onMedia);

            this._onVisibility = () => (document.hidden ? this.pause() : this.resume());
            document.addEventListener('visibilitychange', this._onVisibility);

            if (this._reduced) {
                this.$el.setAttribute('data-ready', 'true');
                return;
            }

            if (config.startOnVisible !== false && typeof IntersectionObserver === 'function') {
                this._visible = false;
                this._observer = new IntersectionObserver((entries) => {
                    this._visible = entries.some((entry) => entry.isIntersecting);
                    if (this._visible) this.resume();
                    else this.pause();
                }, { threshold: 0.1 });
                this._observer.observe(this.$el);
            }

            this.begin();
        },

        begin() {
            if (this._started || this._reduced) return;

            this._started = true;
            this._state = architectTypedTextInitialState();
            this.shown = '';
            this.$el.setAttribute('data-ready', 'true');
            this.schedule(Math.max(0, Number(config.startDelay) || 0));
        },

        schedule(delay) {
            clearTimeout(this._timer);
            this._timer = setTimeout(() => this.tick(), delay);
        },

        tick() {
            // Off screen or in a hidden tab: wait here. resume() carries on from this step.
            if (document.hidden || !this._visible) {
                this._stalled = true;
                return;
            }

            const counts = characters.map((c) => c.length);
            const { state, delay } = architectTypedTextStep(this._state, {
                counts,
                loop: Boolean(config.loop),
                typeSpeed: Number(config.typeSpeed) || 60,
                deleteSpeed: Number(config.deleteSpeed) || 35,
                pause: Number(config.pause) || 1500,
                gap: Number(config.gap) || 300,
            });

            this._state = state;
            this.shown = characters[state.index].slice(0, state.length).join('');
            this.$el.setAttribute('data-phase', state.phase);

            if (delay === null) {
                this.$el.dispatchEvent(new CustomEvent('architect:typed-text:finished', { bubbles: true }));
                return;
            }

            this.schedule(delay);
        },

        /** Stops the animation; `reset` goes back to the first string, still. */
        stop(reset = false) {
            clearTimeout(this._timer);
            this._started = false;
            this._stalled = false;
            if (reset) {
                this.shown = strings[0] ?? '';
                this._state = architectTypedTextInitialState();
                this.$el.removeAttribute('data-phase');
            }
        },

        pause() {
            clearTimeout(this._timer);
            if (this._started && this._state.phase !== 'done') this._stalled = true;
        },

        resume() {
            if (this._stalled && !this._reduced && !document.hidden && this._visible) {
                this._stalled = false;
                this.schedule(0);
            }
        },

        destroy() {
            clearTimeout(this._timer);
            this._observer?.disconnect();
            this._media?.removeEventListener?.('change', this._onMedia);
            document.removeEventListener('visibilitychange', this._onVisibility);
        },
    };
}

export function registerArchitectTypedText(Alpine) {
    Alpine.data('architectTypedText', architectTypedText);
}
