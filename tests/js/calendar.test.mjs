import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectCalendar, architectCalendarKeyTarget, architectCalendarSlot } from '../../resources/js/components/architectCalendar.js';

const key = (k, date, weekStartsOn = 1, shift = false) => architectCalendarKeyTarget(k, date, weekStartsOn, shift);

test('arrows move a day or a week', () => {
    assert.equal(key('ArrowLeft', '2026-11-26'), '2026-11-25');
    assert.equal(key('ArrowRight', '2026-11-30'), '2026-12-01');
    assert.equal(key('ArrowUp', '2026-11-03'), '2026-10-27');
    assert.equal(key('ArrowDown', '2026-11-26'), '2026-12-03');
});

test('Home and End go to the ends of the week, whichever day it starts on', () => {
    assert.equal(key('Home', '2026-11-26', 1), '2026-11-23');
    assert.equal(key('End', '2026-11-26', 1), '2026-11-29');
    assert.equal(key('Home', '2026-11-26', 0), '2026-11-22');
    assert.equal(key('End', '2026-11-26', 0), '2026-11-28');
    assert.equal(key('Home', '2026-11-23', 1), '2026-11-23', 'already there');
    assert.equal(key('End', '2026-11-29', 1), '2026-11-29');
});

test('Page keys move a month, or a year with shift, without overflowing', () => {
    assert.equal(key('PageUp', '2026-11-26'), '2026-10-26');
    assert.equal(key('PageDown', '2026-01-31'), '2026-02-28');
    assert.equal(key('PageDown', '2026-11-26', 1, true), '2027-11-26');
    assert.equal(key('PageUp', '2024-02-29', 1, true), '2023-02-28');
});

test('year and daylight saving changes do not shift the date', () => {
    assert.equal(key('ArrowRight', '2026-03-28'), '2026-03-29');
    assert.equal(key('ArrowRight', '2026-03-29'), '2026-03-30');
    assert.equal(key('ArrowRight', '2026-12-31'), '2027-01-01');
    assert.equal(key('ArrowLeft', '2026-01-01'), '2025-12-31');
});

test('other keys are not ours', () => {
    assert.equal(key('Enter', '2026-11-26'), null);
    assert.equal(key('a', '2026-11-26'), null);
});

test('a click is turned into the half hour under the pointer', () => {
    // A 24 hour column 1440px tall: 1px per minute.
    assert.equal(architectCalendarSlot('2026-11-26', 0, 1440, 0, 1440), '2026-11-26T00:00');
    assert.equal(architectCalendarSlot('2026-11-26', 569, 1440, 0, 1440), '2026-11-26T09:00');
    assert.equal(architectCalendarSlot('2026-11-26', 570, 1440, 0, 1440), '2026-11-26T09:30');
    assert.equal(architectCalendarSlot('2026-11-26', 1439, 1440, 0, 1440), '2026-11-26T23:30');
});

test('a cropped column starts at its first hour', () => {
    // 8:00 to 18:00 in 600px.
    assert.equal(architectCalendarSlot('2026-11-26', 0, 600, 480, 600), '2026-11-26T08:00');
    assert.equal(architectCalendarSlot('2026-11-26', 300, 600, 480, 600), '2026-11-26T13:00');
});

test('a pointer outside the column is clamped to its edges', () => {
    assert.equal(architectCalendarSlot('2026-11-26', -50, 1440, 0, 1440), '2026-11-26T00:00');
    assert.equal(architectCalendarSlot('2026-11-26', 5000, 1440, 0, 1440), '2026-11-26T23:30');
});

function mount(cells, options = {}) {
    const cellEls = cells.map((date, i) => {
        const el = {
            dataset: { date },
            attrs: { tabindex: i === 0 ? '0' : '-1' },
            classList: { contains: (c) => c === 'arch-calendar__day' },
            setAttribute(n, v) { el.attrs[n] = v; },
            focus() { el.focused = true; },
            click() { el.clicked = true; },
        };

        return el;
    });
    const root = {
        listeners: {},
        addEventListener: (n, fn) => { root.listeners[n] = fn; },
        querySelector: (s) => cellEls.find((c) => s.includes(`"${c.dataset.date}"`)) ?? null,
        querySelectorAll: () => cellEls.filter((c) => c.attrs.tabindex === '0'),
    };
    const c = architectCalendar(options);
    c.$el = root;
    globalThis.MutationObserver = class { observe() {} disconnect() {} };
    c.init();

    return { c, cellEls };
}

const press = (cell, k, extra = {}) => {
    const event = { target: cell, key: k, altKey: false, ctrlKey: false, metaKey: false, shiftKey: false, prevented: false, preventDefault() { this.prevented = true; }, ...extra };

    return event;
};

test('an arrow moves focus to the next cell on screen and makes it the tab stop', () => {
    const { c, cellEls } = mount(['2026-11-25', '2026-11-26']);
    const event = press(cellEls[0], 'ArrowRight');

    c.onKey(event);

    assert.equal(event.prevented, true);
    assert.equal(cellEls[1].focused, true);
    assert.equal(cellEls[1].attrs.tabindex, '0');
    assert.equal(cellEls[0].attrs.tabindex, '-1');
});

test('an arrow past the grid asks the server for that date and focuses it when it arrives', () => {
    const asked = [];
    const { c, cellEls } = mount(['2026-11-26'], { onGoTo: (d) => asked.push(d) });

    c.onKey(press(cellEls[0], 'ArrowDown'));

    assert.deepEqual(asked, ['2026-12-03']);
    assert.equal(c.pendingFocus, '2026-12-03');

    cellEls.push({ dataset: { date: '2026-12-03' }, attrs: { tabindex: '-1' }, setAttribute(n, v) { this.attrs[n] = v; }, focus() { this.focused = true; } });
    c.applyPendingFocus();

    assert.equal(cellEls[1].focused, true);
    assert.equal(c.pendingFocus, null);
});

test('Enter and Space choose the day; modified keys and other targets are ignored', () => {
    const { c, cellEls } = mount(['2026-11-26']);

    c.onKey(press(cellEls[0], 'Enter'));
    assert.equal(cellEls[0].clicked, true);

    cellEls[0].clicked = false;
    c.onKey(press(cellEls[0], ' '));
    assert.equal(cellEls[0].clicked, true);

    const asked = [];
    const m = mount(['2026-11-26'], { onGoTo: (d) => asked.push(d) });
    m.c.onKey(press(m.cellEls[0], 'ArrowDown', { ctrlKey: true }));
    m.c.onKey(press({ classList: { contains: () => false } }, 'ArrowDown'));
    assert.deepEqual(asked, []);
});

test('the week start is respected for Home and End', () => {
    const { c, cellEls } = mount(['2026-11-22', '2026-11-26'], { weekStartsOn: 0 });

    c.onKey(press(cellEls[1], 'Home'));

    assert.equal(cellEls[0].focused, true);
});

function mountWithWire(options) {
    const calls = [];
    const watchers = {};
    const root = { listeners: {}, addEventListener: (n, fn) => { root.listeners[n] = fn; } };
    const c = architectCalendar(options);
    c.$el = root;
    c.$wire = {
        setHiddenLayers: (keys) => calls.push(['setHiddenLayers', keys]),
        selectDate: (slot) => calls.push(['selectDate', slot]),
        selectDateDouble: (slot) => calls.push(['selectDateDouble', slot]),
        $watch: (name, fn) => { watchers[name] = fn; },
    };
    globalThis.MutationObserver = class { observe() {} disconnect() {} };
    const store = new Map();
    globalThis.window = { localStorage: { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, v) } };
    c.init();

    return { c, calls, watchers, root, store };
}

const slotEvent = () => ({
    clientY: 150,
    target: {
        closest: (selector) => selector === '.arch-calendar__col'
            ? { dataset: { date: '2026-11-26', gridStart: '0', gridMinutes: '1440' }, getBoundingClientRect: () => ({ top: 0, height: 1440 }) }
            : null,
    },
});

test('hidden layers are restored from this browser and kept up to date', () => {
    const { calls, watchers, store } = (() => {
        const m = mountWithWire({ rememberLayers: 'cal:home' });
        return m;
    })();

    assert.deepEqual(calls, [], 'nothing stored yet, so the defaults stay');

    watchers.hiddenLayers(['rota']);
    assert.equal(store.get('cal:home'), '["rota"]');

    const again = (() => {
        globalThis.window = { localStorage: { getItem: () => '["rota", 7, "trips"]', setItem() {} } };
        const m = architectCalendar({ rememberLayers: 'cal:home' });
        const seen = [];
        m.$el = { addEventListener() {} };
        m.$wire = { setHiddenLayers: (k) => seen.push(k), $watch() {} };
        m.init();
        return seen;
    })();

    assert.deepEqual(again, [['rota', 'trips']], 'non-string entries are dropped');
});

test('unreadable storage keeps the defaults instead of failing', () => {
    globalThis.window = { localStorage: { getItem: () => '{not json', setItem() { throw new Error('full'); } } };
    const c = architectCalendar({ rememberLayers: 'cal:home' });
    const calls = [];
    const watchers = {};
    c.$el = { addEventListener() {} };
    c.$wire = { setHiddenLayers: (k) => calls.push(k), $watch: (n, fn) => { watchers[n] = fn; } };
    globalThis.MutationObserver = class { observe() {} disconnect() {} };

    c.init();
    watchers.hiddenLayers(['a']);

    assert.deepEqual(calls, []);
});

test('a calendar that does not remember layers never touches storage', () => {
    globalThis.window = undefined;
    const { calls } = mountWithWire({});
    assert.deepEqual(calls, []);
});

test('a double click on a slot is only sent to the server when it handles one', () => {
    const without = mountWithWire({});
    assert.equal(without.root.listeners.dblclick, undefined);

    const withHandler = mountWithWire({ doubleClickDates: true });
    withHandler.root.listeners.dblclick(slotEvent());
    withHandler.root.listeners.click(slotEvent());

    assert.deepEqual(withHandler.calls, [['selectDateDouble', '2026-11-26T02:30'], ['selectDate', '2026-11-26T02:30']]);
});
