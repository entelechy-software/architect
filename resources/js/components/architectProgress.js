/**
 * Polling for <livewire:architect-progress-notifications />.
 *
 * Polls quickly while a job is running (the server marks the root `data-active="true"`) and slowly otherwise, so a
 * job started elsewhere is still noticed. Starting a job from the page should call `boost()`, which polls quickly for
 * a while even though no job exists yet: dispatch the window event `architect:progress:poll` (or, from Livewire,
 * `$this->dispatch('architect:progress:poll')`). Nothing is requested while the tab is hidden, and the tab catches
 * up the moment it becomes visible again.
 *
 * @param {Object} options
 * @param {number} options.fast          Seconds between polls while active or boosted.
 * @param {number} options.idle          Seconds between polls otherwise.
 * @param {number} options.boostSeconds  How long a boost keeps the fast rate.
 */
export function architectProgressTray({ fast = 2, idle = 15, boostSeconds = 30 } = {}) {
    return {
        timer: null,
        destroyed: false,
        boostUntil: 0,
        onVisible: null,

        init() {
            this.onVisible = () => {
                if (!document.hidden) this.poll();
            };
            document.addEventListener('visibilitychange', this.onVisible);
            this.schedule();
        },

        /** Seconds until the next poll. */
        interval(now = Date.now()) {
            const active = this.$root?.dataset?.active === 'true';

            return active || now < this.boostUntil ? fast : idle;
        },

        schedule() {
            clearTimeout(this.timer);
            if (this.destroyed) return;

            this.timer = setTimeout(() => this.poll(), this.interval() * 1000);
        },

        poll() {
            clearTimeout(this.timer);

            if (document.hidden) {
                this.schedule();

                return;
            }

            Promise.resolve(this.$wire.$refresh()).finally(() => this.schedule());
        },

        boost() {
            this.boostUntil = Date.now() + boostSeconds * 1000;
            this.poll();
        },

        destroy() {
            this.destroyed = true;
            clearTimeout(this.timer);
            document.removeEventListener('visibilitychange', this.onVisible);
        },
    };
}

export function registerArchitectProgress(Alpine) {
    Alpine.data('architectProgressTray', architectProgressTray);
}
