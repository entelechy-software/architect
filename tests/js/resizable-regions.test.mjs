import assert from 'node:assert/strict';
import test from 'node:test';
import { createArchitectResizableRegions, registerArchitectResizableRegions } from '../../resources/js/components/architectResizableRegions.js';

const panes = [
    { key: 'first', label: 'First', size: 30, min: 10, max: 70, collapsible: true },
    { key: 'second', label: 'Second', size: 40, min: 20, max: 80, collapsible: false },
    { key: 'third', label: 'Third', size: 30, min: 10, max: 60, collapsible: true },
];
const messages = { storage: 'storage error', invalid: 'invalid saved sizes', resize: 'resize error' };
const create = (extra = {}) => createArchitectResizableRegions({ name: 'test', panes, orientation: 'horizontal', persist: false, messages, ...extra });

test('registers the factory', () => {
    let registered;
    registerArchitectResizableRegions({ data(name, factory) { registered = [name, factory]; } });
    assert.deepEqual(registered, ['architectResizableRegions', createArchitectResizableRegions]);
});

test('resizes adjacent panes within bounds, collapses and resets', () => {
    const regions = create();
    regions.init();
    regions.resize(0, 100);
    assert.deepEqual(regions.sizes, [50, 20, 30]);
    regions.toggle(0);
    assert.deepEqual(regions.sizes, [0, 70, 30]);
    regions.resize(0, 10);
    assert.equal(regions.error, messages.resize);
    regions.toggle(0);
    assert.deepEqual(regions.sizes, [50, 20, 30]);
    regions.toggle(2);
    assert.deepEqual(regions.sizes, [50, 50, 0]);
    regions.reset();
    assert.deepEqual(regions.sizes, [30, 40, 30]);
    assert.equal(regions.error, '');
});

test('fractional drag sizes remain valid for persistence after reaching bounds', () => {
    const regions = create();
    regions.resize(0, 37.123456789);
    regions.resize(0, 100);
    assert.deepEqual(regions.sizes, [50, 20, 30]);
    assert.equal(regions.validState({ version: 1, keys: panes.map(pane => pane.key), sizes: regions.sizes }), true);
});

test('reports collapse when the adjacent pane cannot accept the space', () => {
    const regions = create({ panes: [
        { ...panes[0], size: 50 },
        { ...panes[1], size: 50, max: 80 },
    ] });
    regions.toggle(0);
    assert.deepEqual(regions.sizes, [50, 50]);
    assert.equal(regions.error, messages.resize);
});

test('keyboard and pointer use visual direction and the usable track size', () => {
    const original = globalThis.getComputedStyle;
    globalThis.getComputedStyle = () => ({ direction: 'rtl' });
    try {
        const regions = create();
        regions.$refs = { track: {
            getBoundingClientRect: () => ({ width: 320, height: 100 }),
            querySelectorAll: () => [0, 1].map(() => ({ getBoundingClientRect: () => ({ width: 10, height: 10 }) })),
        } };
        let prevented = false;
        regions.key({ key: 'ArrowRight', preventDefault() { prevented = true; } }, 0);
        assert.equal(prevented, true);
        assert.equal(regions.sizes[0], 29);
        regions.startDrag({ button: 0, pointerId: 1, clientX: 100, currentTarget: { setPointerCapture() {} }, preventDefault() {} }, 0);
        regions.drag({ pointerId: 1, clientX: 70 });
        regions.endDrag({ pointerId: 1 });
        assert.equal(regions.sizes[0], 39);
        assert.equal(regions.sizes[1], 31);
        regions.orientation = 'vertical';
        regions.key({ key: 'ArrowDown', shiftKey: true, preventDefault() {} }, 1);
        assert.equal(regions.sizes[1], 41);
    } finally {
        if (original === undefined) delete globalThis.getComputedStyle;
        else globalThis.getComputedStyle = original;
    }
});

test('persistence is opt-in and reports corrupt or inaccessible storage', () => {
    const original = globalThis.window;
    const data = new Map();
    let calls = 0;
    globalThis.window = { localStorage: {
        getItem(key) { calls++; return data.get(key) ?? null; },
        setItem(key, value) { calls++; data.set(key, value); },
    } };
    try {
        const transient = create();
        transient.init();
        transient.resize(0, 35);
        assert.equal(calls, 0);
        const saved = create({ persist: true });
        saved.init();
        saved.resize(0, 35);
        const restored = create({ persist: true });
        restored.init();
        assert.deepEqual(restored.sizes, [35, 35, 30]);
        data.set('architect:regions:test', '{"version":1,"keys":["first"],"sizes":[100]}');
        const invalid = create({ persist: true });
        invalid.init();
        assert.equal(invalid.error, messages.invalid);
        assert.deepEqual(invalid.sizes, [30, 40, 30]);
        globalThis.window.localStorage.setItem = () => { throw new Error('denied'); };
        invalid.reset();
        assert.equal(invalid.error, messages.storage);
    } finally {
        if (original === undefined) delete globalThis.window;
        else globalThis.window = original;
    }
});
