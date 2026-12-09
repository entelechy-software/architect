export function createArchitectSceneReel(options = {}) {
    return {
        slideCount: Math.max(0, Number(options.slideCount) || 0),
        autoAdvanceMilliseconds: Number(options.autoAdvanceMilliseconds) || null,
        pauseOnHover: options.pauseOnHover !== false,
        current: 0,
        paused: false,
        hovered: false,
        focused: false,
        reducedMotion: false,
        pauseLabel: options.pauseLabel ?? 'Pause slideshow',
        resumeLabel: options.resumeLabel ?? 'Resume slideshow',
        locale: options.locale,
        _timer: null,
        _mediaQuery: null,
        _mediaHandler: null,

        init() {
            if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
                this._mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
                this.reducedMotion = this._mediaQuery.matches;
                this._mediaHandler = (event) => {
                    this.reducedMotion = event.matches;
                    this.syncTimer();
                };
                this._mediaQuery.addEventListener?.('change', this._mediaHandler);
            }

            this.syncTimer();
        },

        destroy() {
            this.clearTimer();
            if (this._mediaQuery && this._mediaHandler) {
                this._mediaQuery.removeEventListener?.('change', this._mediaHandler);
            }
        },

        get positionLabel() {
            if (this.slideCount === 0) return '';
            const format = (value) => this.locale && typeof Intl !== 'undefined'
                ? new Intl.NumberFormat(this.locale).format(value)
                : String(value);
            return `${format(this.current + 1)} / ${format(this.slideCount)}`;
        },

        get shouldPause() {
            return this.paused || this.reducedMotion || this.focused || (this.pauseOnHover && this.hovered);
        },

        next() {
            if (this.slideCount < 2) return;
            this.current = (this.current + 1) % this.slideCount;
            this.syncTimer();
        },

        previous() {
            if (this.slideCount < 2) return;
            this.current = (this.current - 1 + this.slideCount) % this.slideCount;
            this.syncTimer();
        },

        togglePaused() {
            this.paused = !this.paused;
            this.syncTimer();
        },

        onKeydown(event) {
            if (event.altKey || event.ctrlKey || event.metaKey) return;
            const direction = typeof getComputedStyle === 'function'
                ? getComputedStyle(event.currentTarget).direction
                : 'ltr';
            if (event.key === (direction === 'rtl' ? 'ArrowRight' : 'ArrowLeft')) {
                event.preventDefault();
                this.previous();
            } else if (event.key === (direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight')) {
                event.preventDefault();
                this.next();
            }
        },

        onPointerEnter() {
            this.hovered = true;
            this.syncTimer();
        },

        onPointerLeave() {
            this.hovered = false;
            this.syncTimer();
        },

        onFocusIn() {
            this.focused = true;
            this.syncTimer();
        },

        onFocusOut(event) {
            if (event.currentTarget.contains(event.relatedTarget)) return;
            this.focused = false;
            this.syncTimer();
        },

        clearTimer() {
            if (this._timer !== null) clearInterval(this._timer);
            this._timer = null;
        },

        syncTimer() {
            this.clearTimer();
            if (!this.autoAdvanceMilliseconds || this.slideCount < 2 || this.shouldPause) return;
            this._timer = setInterval(() => {
                this.current = (this.current + 1) % this.slideCount;
            }, this.autoAdvanceMilliseconds);
        },
    };
}

export function registerArchitectSceneReel(Alpine) {
    Alpine.data('architectSceneReel', createArchitectSceneReel);
}
