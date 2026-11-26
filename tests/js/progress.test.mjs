import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectProgressTray } from '../../resources/js/components/architectProgress.js';

const setup = (options = {}, active = false) => {
    const events = new EventTarget();
    globalThis.document = Object.assign(events, { hidden: false });
    const refreshes = [];
    const tray = architectProgressTray({ fast: 2, idle: 15, ...options });
    tray.$root = { dataset: { active: active ? 'true' : 'false' } };
    tray.$wire = { $refresh: () => { refreshes.push(Date.now()); return Promise.resolve(); } };

    return { tray, refreshes, events };
};

test('it polls slowly when nothing is running and quickly when something is', () => {
    const idle = setup({}, false).tray;
    const active = setup({}, true).tray;

    assert.equal(idle.interval(), 15);
    assert.equal(active.interval(), 2);
});

test('a boost polls quickly for a while even though nothing is running yet, then settles back', async () => {
    const { tray, refreshes } = setup({ boostSeconds: 30 }, false);

    tray.boost();
    assert.equal(refreshes.length, 1, 'a boost checks straight away');
    assert.equal(tray.interval(), 2);
    assert.equal(tray.interval(Date.now() + 31000), 15);

    tray.destroy();
});

test('nothing is requested while the tab is hidden, and it catches up when the tab is shown', () => {
    const { tray, refreshes, events } = setup();
    tray.init();
    document.hidden = true;

    tray.poll();
    assert.equal(refreshes.length, 0);

    document.hidden = false;
    events.dispatchEvent(new Event('visibilitychange'));
    assert.equal(refreshes.length, 1);

    tray.destroy();
});

test('destroying the component stops the timer and the visibility listener', () => {
    const { tray, refreshes, events } = setup();
    tray.init();
    tray.destroy();

    events.dispatchEvent(new Event('visibilitychange'));

    assert.equal(refreshes.length, 0);
});
