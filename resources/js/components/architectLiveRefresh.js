/**
 * How long to wait before the next refresh: the interval, doubled for every failure in a row, but never longer than
 * `maxBackoffSeconds` (and never shorter than the interval itself).
 */
export function architectLiveRefreshDelay(seconds, failures, maxBackoffSeconds = 300) {
    const base = seconds * 1000;
    const cap = Math.max(base, maxBackoffSeconds * 1000);

    return Math.min(base * 2 ** Math.max(0, failures), cap);
}

const fill = (template, values) => template.replace(/:(\w+)/g, (match, name) => (name in values ? String(values[name]) : match));

const DEFAULT_MESSAGES = {
    justNow: 'Updated just now',
    seconds: 'Updated :count s ago',
    minutes: 'Updated :count min ago',
    hours: 'Updated :count h ago',
    paused: 'Paused',
    offline: 'Offline',
    retrying: 'Update failed, retrying in :count s',
    refreshing: 'Updating…',
};

/** The age of the data as text: "Updated just now", "Updated 12 s ago", "Updated 3 min ago", "Updated 2 h ago". */
export function architectLiveRefreshAge(ageSeconds, messages = {}) {
    const m = { ...DEFAULT_MESSAGES, ...messages };
    if (ageSeconds < 5) return m.justNow;
    if (ageSeconds < 60) return fill(m.seconds, { count: Math.floor(ageSeconds) });
    if (ageSeconds < 3600) return fill(m.minutes, { count: Math.floor(ageSeconds / 60) });

    return fill(m.hours, { count: Math.floor(ageSeconds / 3600) });
}

/**
 * The indicator's text for a status. `paused` and `offline` still say how old the data is; `retrying` says when the next try is.
 *
 * @param {{status: string, ageSeconds: number|null, retryInSeconds: number|null}} state
 */
export function architectLiveRefreshLabel({ status, ageSeconds, retryInSeconds }, messages = {}) {
    const m = { ...DEFAULT_MESSAGES, ...messages };
    const age = ageSeconds === null ? '' : architectLiveRefreshAge(ageSeconds, messages);

    switch (status) {
        case 'refreshing': return m.refreshing;
        case 'retrying': return fill(m.retrying, { count: Math.max(0, Math.ceil(retryInSeconds ?? 0)) });
        case 'paused': return age ? `${m.paused} · ${age}` : m.paused;
        case 'offline': return age ? `${m.offline} · ${age}` : m.offline;
        default: return age;
    }
}

/**
 * Keeps calling `refresh()` every `seconds`. It is a small state machine with no DOM of its own: the page's visibility, the
 * network and the user's pause are inputs, the timer is an output.
 *
 * - While the tab is hidden (with `pauseWhenHidden`) or the browser is offline or the user has paused, no timer runs. When
 *   the tab is shown or the network returns, it refreshes at once if the data is older than the interval, otherwise it waits
 *   out the rest of the interval.
 * - If `refresh()` throws or returns false, the wait doubles (up to `maxBackoffSeconds`) until one succeeds.
 * - If `canRefresh()` says no (the user is dragging, typing...), it asks again in a moment instead of refreshing.
 * - A refresh never starts while another is running.
 *
 * `env` exists for tests: now, setTimeout, clearTimeout, document, window and navigator.
 *
 * @param {Object}   options
 * @param {number}   options.seconds
 * @param {boolean}  options.pauseWhenHidden
 * @param {number}   options.maxBackoffSeconds
 * @param {Function} options.refresh       May return a promise; false (or a rejection) means it failed.
 * @param {Function} options.canRefresh
 * @param {Function} options.onChange      Called with `status()` whenever anything visible changes.
 * @param {Function} options.onUpdated     Called after each successful refresh.
 */
export function createLiveRefresh({ seconds, pauseWhenHidden = true, maxBackoffSeconds = 300, refresh, canRefresh = () => true, onChange = () => {}, onUpdated = () => {}, busyRetryMs = 1500, env = {} } = {}) {
    const now = env.now ?? (() => Date.now());
    const setTimer = env.setTimeout ?? ((fn, ms) => setTimeout(fn, ms));
    const clearTimer = env.clearTimeout ?? ((id) => clearTimeout(id));
    const doc = env.document ?? (typeof document !== 'undefined' ? document : null);
    const win = env.window ?? (typeof window !== 'undefined' ? window : null);
    const nav = env.navigator ?? (typeof navigator !== 'undefined' ? navigator : null);

    const state = { stopped: true, paused: false, hidden: false, offline: false, refreshing: false, failures: 0, lastUpdatedAt: null, nextAt: null, timer: null };
    const listeners = [];

    const blocked = () => state.stopped || state.paused || state.offline || (pauseWhenHidden && state.hidden);

    const status = () => {
        let name = 'live';
        if (state.stopped) name = 'stopped';
        else if (state.paused) name = 'paused';
        else if (state.offline) name = 'offline';
        else if (pauseWhenHidden && state.hidden) name = 'hidden';
        else if (state.refreshing) name = 'refreshing';
        else if (state.failures > 0) name = 'retrying';

        return {
            status: name,
            paused: state.paused,
            failures: state.failures,
            ageSeconds: state.lastUpdatedAt === null ? null : (now() - state.lastUpdatedAt) / 1000,
            retryInSeconds: state.nextAt === null ? null : Math.max(0, (state.nextAt - now()) / 1000),
            remainingSeconds: state.nextAt === null ? null : Math.max(0, (state.nextAt - now()) / 1000),
        };
    };

    const notify = () => onChange(status());

    const cancel = () => {
        if (state.timer !== null) clearTimer(state.timer);
        state.timer = null;
        state.nextAt = null;
    };

    const schedule = (delayMs) => {
        cancel();
        if (blocked()) {
            notify();
            return;
        }

        const delay = delayMs ?? architectLiveRefreshDelay(seconds, state.failures, maxBackoffSeconds);
        state.nextAt = now() + delay;
        state.timer = setTimer(tick, delay);
        notify();
    };

    const run = async () => {
        if (state.refreshing || state.stopped) return;

        cancel();
        state.refreshing = true;
        notify();

        let ok = true;
        try {
            ok = (await refresh()) !== false;
        } catch {
            ok = false;
        }

        state.refreshing = false;
        if (state.stopped) return;

        if (ok) {
            state.failures = 0;
            state.lastUpdatedAt = now();
            onUpdated();
        } else {
            state.failures += 1;
        }

        schedule();
    };

    function tick() {
        state.timer = null;
        state.nextAt = null;

        if (blocked()) {
            notify();
            return;
        }

        if (!canRefresh()) {
            schedule(busyRetryMs);
            return;
        }

        run();
    }

    /** After a pause, a hidden tab or a lost connection: refresh soon if the data is stale, otherwise finish the interval. */
    const resumeSchedule = () => {
        if (blocked()) {
            cancel();
            notify();
            return;
        }

        if (state.refreshing) return;

        const age = state.lastUpdatedAt === null ? Infinity : now() - state.lastUpdatedAt;
        const wait = architectLiveRefreshDelay(seconds, state.failures, maxBackoffSeconds);
        schedule(age >= wait ? 250 : wait - age);
    };

    const onVisibility = () => {
        state.hidden = Boolean(doc?.hidden);
        resumeSchedule();
    };

    const onOnline = () => {
        state.offline = false;
        resumeSchedule();
    };

    const onOffline = () => {
        state.offline = true;
        resumeSchedule();
    };

    const listen = (target, type, fn) => {
        if (!target?.addEventListener) return;
        target.addEventListener(type, fn);
        listeners.push(() => target.removeEventListener(type, fn));
    };

    return {
        status,

        start() {
            if (!state.stopped) return;

            state.stopped = false;
            state.hidden = Boolean(doc?.hidden);
            state.offline = nav ? nav.onLine === false : false;
            // The page has just been drawn, so its data is as fresh as it will get.
            state.lastUpdatedAt = now();
            listen(doc, 'visibilitychange', onVisibility);
            listen(win, 'online', onOnline);
            listen(win, 'offline', onOffline);
            resumeSchedule();
        },

        stop() {
            state.stopped = true;
            cancel();
            listeners.splice(0).forEach((remove) => remove());
            notify();
        },

        pause() {
            if (state.paused) return;
            state.paused = true;
            cancel();
            notify();
        },

        resume() {
            if (!state.paused) return;
            state.paused = false;
            resumeSchedule();
        },

        toggle() {
            if (state.paused) this.resume();
            else this.pause();
        },

        /** Refresh now (a manual refresh button, or after your own change), and restart the interval from here. */
        refreshNow() {
            return run();
        },
    };
}

const EDITABLE = 'input:not([type="checkbox"]):not([type="radio"]):not([type="button"]):not([type="submit"]):not([type="range"]), textarea, select, [contenteditable=""], [contenteditable="true"]';

/**
 * Whether the user is in the middle of something a refresh would disturb, inside `host`: a drag in progress, a field
 * being typed in, the pointer held down, a table row being edited, or anything marked `data-live-refresh-hold`.
 */
export function architectLiveRefreshBusy(host, { pointerDown = false, active = typeof document !== 'undefined' ? document.activeElement : null } = {}) {
    if (!host) return false;
    if (pointerDown) return true;
    if (host.querySelector('.sortable-chosen, .sortable-ghost, .sortable-drag, .arch-row--editing, [data-live-refresh-hold]')) return true;

    return Boolean(active && host.contains(active) && active.matches?.(EDITABLE));
}

/**
 * Keeps the Livewire component this sits in fresh. Put it on a small element (the indicator); it refreshes the whole
 * enclosing component through `$wire`.
 *
 * @param {Object}   options
 * @param {number}   options.seconds
 * @param {boolean}  options.pauseWhenHidden
 * @param {number}   options.maxBackoff     Seconds.
 * @param {string}   options.method         Livewire method to call: `$refresh` (default), or one of yours.
 * @param {Array}    options.args           Arguments for `method`.
 * @param {?string}  options.name           Sent as `detail.name` of `architect:live-refresh:updated`.
 * @param {Object}   options.messages       Indicator text templates (see DEFAULT_MESSAGES).
 */
export function architectLiveRefresh({ seconds = 30, pauseWhenHidden = true, maxBackoff = 300, method = '$refresh', args = [], name = null, messages = {} } = {}) {
    return {
        label: '',
        status: 'live',
        paused: false,
        controller: null,
        ticker: null,
        pointerDown: false,
        warned: false,
        cleanup: [],

        init() {
            this.host = this.$el.closest?.('[wire\\:id]') ?? this.$el;

            const on = (target, type, fn) => {
                target.addEventListener(type, fn, true);
                this.cleanup.push(() => target.removeEventListener(type, fn, true));
            };
            on(this.host, 'pointerdown', () => { this.pointerDown = true; });
            on(window, 'pointerup', () => { this.pointerDown = false; });
            on(window, 'pointercancel', () => { this.pointerDown = false; });
            on(window, 'dragend', () => { this.pointerDown = false; });

            this.controller = createLiveRefresh({
                seconds,
                pauseWhenHidden,
                maxBackoffSeconds: maxBackoff,
                refresh: () => this.call(),
                canRefresh: () => !architectLiveRefreshBusy(this.host, { pointerDown: this.pointerDown }),
                onChange: (snapshot) => this.sync(snapshot),
                onUpdated: () => window.dispatchEvent(new CustomEvent('architect:live-refresh:updated', { detail: { name, at: Date.now() } })),
            });

            this.controller.start();
            // The age text moves on without any request, so it needs its own clock.
            this.ticker = setInterval(() => { if (!document.hidden) this.sync(); }, 1000);
        },

        destroy() {
            clearInterval(this.ticker);
            this.cleanup.splice(0).forEach((fn) => fn());
            this.controller?.stop();
        },

        async call() {
            const wire = this.$wire;

            if (!wire) {
                if (!this.warned) console.warn('[architectLiveRefresh] needs to sit inside a Livewire component.');
                this.warned = true;

                return false;
            }

            // A failed background refresh is handled by the back-off, so keep Livewire from covering the page with its
            // error dialog for it. Only requests carrying this action are affected.
            const stopQuieting = typeof wire.$interceptRequest === 'function'
                ? wire.$interceptRequest(method, ({ onError }) => onError(({ preventDefault }) => preventDefault()))
                : null;

            try {
                if (method === '$refresh') await wire.$refresh();
                else await wire.call(method, ...args);
            } finally {
                stopQuieting?.();
            }

            return true;
        },

        sync(snapshot = this.controller?.status()) {
            if (!snapshot) return;

            this.status = snapshot.status;
            this.paused = snapshot.paused;
            this.label = architectLiveRefreshLabel(snapshot, messages);
        },

        toggle() {
            this.controller?.toggle();
        },

        refreshNow() {
            return this.controller?.refreshNow();
        },
    };
}

export function registerArchitectLiveRefresh(Alpine) {
    Alpine.data('architectLiveRefresh', architectLiveRefresh);
}
