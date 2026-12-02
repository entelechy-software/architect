export function architectCountUp(target) {
    return {
        n: target,
        frame: null,
        media: null,
        onMotionChange: null,

        init() {
            this.media = typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
            this.onMotionChange = () => {
                if (this.media.matches) {
                    if (this.frame !== null) cancelAnimationFrame(this.frame);
                    this.frame = null;
                    this.n = target;
                }
            };
            this.media?.addEventListener?.('change', this.onMotionChange);
            if (this.media?.matches) return;

            this.n = 0;
            let start = null;
            const step = (time) => {
                if (start === null) start = time;
                const progress = Math.min((time - start) / 800, 1);
                const eased = progress < 0.5 ? 2 * progress * progress : -1 + (4 - 2 * progress) * progress;
                this.n = progress < 1 ? Math.round(eased * target) : target;
                this.frame = progress < 1 ? requestAnimationFrame(step) : null;
            };
            this.frame = requestAnimationFrame(step);
        },

        destroy() {
            if (this.frame !== null) cancelAnimationFrame(this.frame);
            this.media?.removeEventListener?.('change', this.onMotionChange);
        },
    };
}

export function registerArchitectCountUp(Alpine) {
    Alpine.data('architectCountUp', architectCountUp);
}
