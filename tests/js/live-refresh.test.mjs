import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    architectLiveRefresh,
    architectLiveRefreshAge,
    architectLiveRefreshBusy,
    architectLiveRefreshDelay,
    architectLiveRefreshLabel,
    createLiveRefresh,
} from '../../resources/js/components/architectLiveRefresh.js';

// ── pure helpers ─────────────────────────────────────────────────────────

test('the delay is the interval, doubling per failure, capped', () => {
    assert.equal(architectLiveRefreshDelay(15, 0, 300), 15000);
    assert.equal(architectLiveRefreshDelay(15, 1, 300), 30000);
    assert.equal(architectLiveRefreshDelay(15, 2, 300), 60000);
    assert.equal(architectLiveRefreshDelay(15, 5, 300), 300000, 'capped');
    assert.equal(architectLiveRefreshDelay(15, 20, 300), 300000);
});

test('a cap below the interval never shortens the wait', () => {
    assert.equal(architectLiveRefreshDelay(60, 3, 10), 60000);
});

test('the age reads naturally', () => {
    assert.equal(architectLiveRefreshAge(0), 'Updated just now');
    assert.equal(architectLiveRefreshAge(4.9), 'Updated just now');
    assert.equal(architectLiveRefreshAge(12.4), 'Updated 12 s ago');
    assert.equal(architectLiveRefreshAge(59), 'Updated 59 s ago');
    assert.equal(architectLiveRefreshAge(60), 'Updated 1 min ago');
    assert.equal(architectLiveRefreshAge(3599), 'Updated 59 min ago');
    assert.equal(architectLiveRefreshAge(7300), 'Updated 2 h ago');
});

test('the label follows the status, in the given language', () => {
    assert.equal(architectLiveRefreshLabel({ status: 'live', ageSeconds: 20, retryInSeconds: null }), 'Updated 20 s ago');
    assert.equal(architectLiveRefreshLabel({ status: 'live', ageSeconds: null, retryInSeconds: null }), '');
    assert.equal(architectLiveRefreshLabel({ status: 'paused', ageSeconds: 70, retryInSeconds: null }), 'Paused · Updated 1 min ago');
    assert.equal(architectLiveRefreshLabel({ status: 'offline', ageSeconds: 1, retryInSeconds: null }), 'Offline · Updated just now');
    assert.equal(architectLiveRefreshLabel({ status: 'retrying', ageSeconds: 5, retryInSeconds: 29.2 }), 'Update failed, retrying in 30 s');
    assert.equal(architectLiveRefreshLabel({ status: 'refreshing', ageSeconds: 5, retryInSeconds: null }), 'Updating…');
    assert.equal(architectLiveRefreshLabel({ status: 'live', ageSeconds: 9, retryInSeconds: null }, { seconds: 'Mis à jour il y a :count s' }), 'Mis à jour il y a 9 s');
});

test('hidden is not a status text of its own', () => {
    assert.equal(architectLiveRefreshLabel({ status: 'hidden', ageSeconds: 30, retryInSeconds: null }), 'Updated 30 s ago');
});

// ── the controller, on a fake clock ──────────────────────────────────────

function world({ hidden = false, online = true } = {}) {
    const w = { time: 0, timers: [], nextId: 1, calls: 0, results: [], changes: [], updates: 0, canRefresh: true };

    w.document = { hidden, handlers: {}, addEventListener(t, f) { (this.handlers[t] ??= []).push(f); }, removeEventListener(t, f) { this.handlers[t] = (this.handlers[t] ?? []).filter((x) => x !== f); } };
    w.window = { handlers: {}, addEventListener(t, f) { (this.handlers[t] ??= []).push(f); }, removeEventListener(t, f) { this.handlers[t] = (this.handlers[t] ?? []).filter((x) => x !== f); } };
    w.navigator = { onLine: online };
    w.env = {
        now: () => w.time,
        setTimeout: (fn, ms) => { const id = w.nextId++; w.timers.push({ id, at: w.time + ms, fn }); return id; },
        clearTimeout: (id) => { w.timers = w.timers.filter((t) => t.id !== id); },
        document: w.document, window: w.window, navigator: w.navigator,
    };

    w.advance = async (ms) => {
        const end = w.time + ms;
        for (;;) {
            const due = w.timers.filter((t) => t.at <= end).sort((a, b) => a.at - b.at || a.id - b.id)[0];
            if (!due) break;
            w.timers = w.timers.filter((t) => t !== due);
            w.time = due.at;
            due.fn();
            await flush();
        }
        w.time = end;
        await flush();
    };
    w.fire = async (target, type) => { (target.handlers[type] ?? []).forEach((f) => f()); await flush(); };

    return w;
}

const flush = async () => { for (let i = 0; i < 5; i++) await Promise.resolve(); };

function make(w, options = {}) {
    return createLiveRefresh({
        seconds: 10,
        refresh: async () => { w.calls++; const r = w.results.shift(); if (r instanceof Error) throw r; return r; },
        canRefresh: () => w.canRefresh,
        onChange: (s) => w.changes.push(s.status),
        onUpdated: () => { w.updates++; },
        env: w.env,
        ...options,
    });
}

test('it refreshes once per interval', async () => {
    const w = world();
    const live = make(w);
    live.start();

    await w.advance(9999);
    assert.equal(w.calls, 0);

    await w.advance(1);
    assert.equal(w.calls, 1);

    await w.advance(10000);
    assert.equal(w.calls, 2);
    assert.equal(w.updates, 2);
});

test('it does not start another refresh while one is running', async () => {
    const w = world();
    let release;
    const live = make(w, { refresh: () => { w.calls++; return new Promise((r) => { release = r; }); } });
    live.start();

    await w.advance(10000);
    assert.equal(w.calls, 1);
    assert.equal(live.status().status, 'refreshing');

    live.refreshNow();
    await w.advance(50000);
    assert.equal(w.calls, 1, 'still the same one');

    release(true);
    await flush();
    assert.equal(live.status().status, 'live');
});

test('while the tab is hidden nothing is requested, and on return stale data is refreshed at once', async () => {
    const w = world();
    const live = make(w);
    live.start();

    w.document.hidden = true;
    await w.fire(w.document, 'visibilitychange');
    assert.equal(live.status().status, 'hidden');
    assert.equal(w.timers.length, 0, 'no timer at all while hidden');

    await w.advance(120000);
    assert.equal(w.calls, 0);

    w.document.hidden = false;
    await w.fire(w.document, 'visibilitychange');
    await w.advance(300);
    assert.equal(w.calls, 1, 'caught up straight away');
});

test('coming back to a tab with fresh data waits out the rest of the interval', async () => {
    const w = world();
    const live = make(w);
    live.start();

    await w.advance(3000);
    w.document.hidden = true;
    await w.fire(w.document, 'visibilitychange');
    w.document.hidden = false;
    await w.fire(w.document, 'visibilitychange');

    await w.advance(6900);
    assert.equal(w.calls, 0);
    await w.advance(200);
    assert.equal(w.calls, 1);
});

test('without pauseWhenHidden a hidden tab keeps refreshing', async () => {
    const w = world({ hidden: true });
    const live = make(w, { pauseWhenHidden: false });
    live.start();

    await w.advance(10000);

    assert.equal(w.calls, 1);
    assert.equal(live.status().status, 'live');
});

test('a tab that starts hidden does not refresh until shown', async () => {
    const w = world({ hidden: true });
    const live = make(w);
    live.start();

    await w.advance(60000);
    assert.equal(w.calls, 0);

    w.document.hidden = false;
    await w.fire(w.document, 'visibilitychange');
    await w.advance(300);
    assert.equal(w.calls, 1);
});

test('failures back off: 10, 20, 40 seconds, then one success resets it', async () => {
    const w = world();
    w.results = [false, new Error('network'), false, true];
    const live = make(w);
    live.start();

    await w.advance(10000);
    assert.equal(w.calls, 1);
    assert.equal(live.status().status, 'retrying');
    assert.equal(live.status().failures, 1);

    await w.advance(19999);
    assert.equal(w.calls, 1);
    await w.advance(1);
    assert.equal(w.calls, 2);

    await w.advance(39999);
    assert.equal(w.calls, 2);
    await w.advance(1);
    assert.equal(w.calls, 3);
    assert.equal(live.status().failures, 3);

    await w.advance(80000);
    assert.equal(w.calls, 4);
    assert.equal(live.status().status, 'live');
    assert.equal(live.status().failures, 0);

    await w.advance(10000);
    assert.equal(w.calls, 5, 'back to the normal interval');
});

test('the backoff stops growing at the maximum', async () => {
    const w = world();
    w.results = Array(10).fill(false);
    const live = make(w, { seconds: 10, maxBackoffSeconds: 60 });
    live.start();

    await w.advance(10000); // fail 1 -> next 20
    await w.advance(20000); // fail 2 -> next 40
    await w.advance(40000); // fail 3 -> next 60 (capped)
    await w.advance(60000);
    await w.advance(60000);

    assert.equal(w.calls, 5);
});

test('retryInSeconds counts down to the next attempt', async () => {
    const w = world();
    w.results = [false];
    const live = make(w);
    live.start();

    await w.advance(10000);
    await w.advance(5000);

    assert.equal(Math.round(live.status().retryInSeconds), 15);
});

test('a busy user is not interrupted: it asks again shortly without counting a failure', async () => {
    const w = world();
    w.canRefresh = false;
    const live = make(w, { busyRetryMs: 1000 });
    live.start();

    await w.advance(10000);
    assert.equal(w.calls, 0);

    await w.advance(5000);
    assert.equal(w.calls, 0);
    assert.equal(live.status().failures, 0);

    w.canRefresh = true;
    await w.advance(1000);
    assert.equal(w.calls, 1);
});

test('pausing stops the timer; resuming refreshes if the data is stale, else finishes the interval', async () => {
    const w = world();
    const live = make(w);
    live.start();

    await w.advance(4000);
    live.pause();
    assert.equal(live.status().status, 'paused');
    assert.equal(w.timers.length, 0);

    await w.advance(1000);
    live.resume();
    await w.advance(4999);
    assert.equal(w.calls, 0, 'only 5 s old at resume, so 5 s remained');
    await w.advance(1);
    assert.equal(w.calls, 1);

    live.pause();
    await w.advance(60000);
    assert.equal(w.calls, 1);
    live.resume();
    await w.advance(300);
    assert.equal(w.calls, 2, 'stale on resume: refreshed at once');
});

test('toggle flips between paused and live', () => {
    const w = world();
    const live = make(w);
    live.start();

    live.toggle();
    assert.equal(live.status().paused, true);
    live.toggle();
    assert.equal(live.status().paused, false);
});

test('going offline pauses it and coming back catches up', async () => {
    const w = world();
    const live = make(w);
    live.start();

    await w.fire(w.window, 'offline');
    assert.equal(live.status().status, 'offline');
    await w.advance(60000);
    assert.equal(w.calls, 0);

    await w.fire(w.window, 'online');
    await w.advance(300);
    assert.equal(w.calls, 1);
});

test('a browser that starts offline waits for the network', async () => {
    const w = world({ online: false });
    const live = make(w);
    live.start();

    await w.advance(60000);

    assert.equal(w.calls, 0);
    assert.equal(live.status().status, 'offline');
});

test('refreshNow refreshes immediately and restarts the interval from there', async () => {
    const w = world();
    const live = make(w);
    live.start();

    await w.advance(6000);
    await live.refreshNow();
    assert.equal(w.calls, 1);

    await w.advance(9999);
    assert.equal(w.calls, 1);
    await w.advance(1);
    assert.equal(w.calls, 2);
});

test('stop clears the timer and the listeners, and a late answer does not reschedule', async () => {
    const w = world();
    let release;
    const live = make(w, { refresh: () => new Promise((r) => { release = r; }) });
    live.start();
    await w.advance(10000);

    live.stop();
    release(true);
    await flush();

    assert.equal(w.timers.length, 0);
    assert.equal((w.document.handlers.visibilitychange ?? []).length, 0);
    assert.equal((w.window.handlers.online ?? []).length, 0);
    assert.equal(w.updates, 0);
});

test('start twice does not double up', async () => {
    const w = world();
    const live = make(w);
    live.start();
    live.start();

    await w.advance(10000);

    assert.equal(w.calls, 1);
});

test('the age grows between refreshes and resets after one', async () => {
    const w = world();
    const live = make(w);
    live.start();

    await w.advance(7000);
    assert.equal(Math.round(live.status().ageSeconds), 7);

    await w.advance(3000);
    assert.equal(Math.round(live.status().ageSeconds), 0);
});

// ── busy guard ───────────────────────────────────────────────────────────

const host = ({ found = false, contains = false } = {}) => ({ querySelector: () => (found ? {} : null), contains: () => contains });

test('a drag, a held pointer, a row being edited or a hold marker make it busy', () => {
    assert.equal(architectLiveRefreshBusy(host({ found: true }), {}), true);
    assert.equal(architectLiveRefreshBusy(host(), { pointerDown: true }), true);
    assert.equal(architectLiveRefreshBusy(host(), { active: null }), false);
    assert.equal(architectLiveRefreshBusy(null), false);
});

test('typing in a field inside the host makes it busy, but a checkbox or a field elsewhere does not', () => {
    const field = (matches) => ({ matches: () => matches });

    assert.equal(architectLiveRefreshBusy(host({ contains: true }), { active: field(true) }), true);
    assert.equal(architectLiveRefreshBusy(host({ contains: true }), { active: field(false) }), false);
    assert.equal(architectLiveRefreshBusy(host({ contains: false }), { active: field(true) }), false);
});

// ── the Alpine component ─────────────────────────────────────────────────

test('without a Livewire component around it, a refresh fails once, with a single warning', async () => {
    const c = architectLiveRefresh({ seconds: 10 });
    const warnings = [];
    const original = console.warn;
    console.warn = (m) => warnings.push(m);

    try {
        assert.equal(await c.call(), false);
        assert.equal(await c.call(), false);
    } finally { console.warn = original; }

    assert.equal(warnings.length, 1);
});

test('it calls $refresh by default and another method with arguments when asked', async () => {
    const calls = [];
    const wire = { $refresh: async () => calls.push(['$refresh']), call: async (m, ...a) => calls.push([m, ...a]) };

    const plain = architectLiveRefresh({});
    plain.$wire = wire;
    assert.equal(await plain.call(), true);

    const custom = architectLiveRefresh({ method: 'checkFingerprint', args: ['abc'] });
    custom.$wire = wire;
    await custom.call();

    assert.deepEqual(calls, [['$refresh'], ['checkFingerprint', 'abc']]);
});

test('a refresh keeps Livewire\'s error dialog away for itself only, and stops doing so afterwards', async () => {
    const events = [];
    let handler;
    const wire = {
        $refresh: async () => { events.push('refresh'); },
        $interceptRequest: (name, cb) => { events.push(`intercept:${name}`); handler = cb; return () => events.push('stop'); },
    };
    const c = architectLiveRefresh({});
    c.$wire = wire;

    await c.call();

    let prevented = false;
    handler({ onError: (fn) => fn({ preventDefault: () => { prevented = true; } }) });
    assert.equal(prevented, true);
    assert.deepEqual(events, ['intercept:$refresh', 'refresh', 'stop']);
});

test('the quieting is removed even when the refresh fails', async () => {
    const events = [];
    const c = architectLiveRefresh({ method: 'poll' });
    c.$wire = { call: async () => { throw new Error('503'); }, $interceptRequest: (name) => { events.push(name); return () => events.push('stop'); } };

    await assert.rejects(c.call());

    assert.deepEqual(events, ['poll', 'stop']);
});

test('sync turns a snapshot into the label, status and paused flag', () => {
    const c = architectLiveRefresh({ messages: { seconds: ':count s' } });

    c.sync({ status: 'paused', paused: true, ageSeconds: 30, retryInSeconds: null });

    assert.equal(c.status, 'paused');
    assert.equal(c.paused, true);
    assert.equal(c.label, 'Paused · 30 s');
});
