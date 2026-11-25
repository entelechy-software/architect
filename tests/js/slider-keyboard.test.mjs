import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    return source.slice(start, source.indexOf('\n/**', start));
};
const keyValue = new Function(`${slice('architectSliderKeyValue')}; return architectSliderKeyValue;`)();
const dial = new Function('architectSliderKeyValue', `${slice('architectDialKnob')}; return architectDialKnob;`)(keyValue);

test('slider keys follow the WAI-ARIA pattern and are clamped', () => {
    assert.equal(keyValue('ArrowRight', 50, 0, 100, 1), 51);
    assert.equal(keyValue('ArrowUp', 50, 0, 100, 1), 51);
    assert.equal(keyValue('ArrowLeft', 50, 0, 100, 1), 49);
    assert.equal(keyValue('ArrowDown', 50, 0, 100, 1), 49);
    assert.equal(keyValue('PageUp', 50, 0, 100, 1), 60);
    assert.equal(keyValue('PageDown', 50, 0, 100, 1), 40);
    assert.equal(keyValue('Home', 50, 0, 100, 1), 0);
    assert.equal(keyValue('End', 50, 0, 100, 1), 100);
    assert.equal(keyValue('ArrowRight', 100, 0, 100, 1), 100);
    assert.equal(keyValue('ArrowLeft', 0, 0, 100, 1), 0);
    assert.equal(keyValue('PageUp', 95, 0, 100, 1), 100);
});

test('unhandled keys are ignored so Tab and typing still work', () => {
    for (const key of ['Tab', 'a', 'Enter', 'Escape', ' ']) {
        assert.equal(keyValue(key, 50, 0, 100, 1), null);
    }
});

test('fractional steps do not accumulate floating point noise', () => {
    let value = 0;
    for (let i = 0; i < 3; i++) value = keyValue('ArrowRight', value, 0, 1, 0.1);
    assert.equal(value, 0.3);
});

test('dial knob keys move the value, repaint and sync to Livewire; other keys are left alone', () => {
    const synced = [];
    const knob = dial({ wireField: 'formData.volume', min: 0, max: 10 });
    const attrs = {};
    knob.$wire = { set: (field, value) => synced.push([field, value]) };
    knob.faceEl = { setAttribute: (k, v) => { attrs[k] = v; } };
    knob.pointerEl = { style: {} };
    knob.readoutEl = {};
    knob.value = 5;

    assert.equal(knob.stepSize(), 0.1);

    let prevented = 0;
    knob.onKey({ key: 'ArrowRight', preventDefault: () => prevented++ });
    assert.equal(knob.value, 5.1);
    assert.deepEqual(synced.at(-1), ['formData.volume', 5.1]);
    assert.equal(attrs['aria-valuenow'], '5.1');
    assert.equal(prevented, 1);

    knob.onKey({ key: 'End', preventDefault: () => prevented++ });
    assert.equal(knob.value, 10);
    assert.equal(knob.angle, 135);

    knob.onKey({ key: 'Tab', preventDefault: () => prevented++ });
    assert.equal(prevented, 2);
    assert.equal(synced.length, 2);
});

test('a wide integer range steps by one', () => {
    const knob = dial({ wireField: 'formData.x', min: 0, max: 360 });
    assert.equal(knob.stepSize(), 1);
});

const moveItem = new Function(`${slice('architectMoveItem')}; return architectMoveItem;`)();
const orderable = new Function('architectMoveItem', `${slice('architectOrderableList')}; return architectOrderableList;`)(moveItem);

test('moving an item returns a reordered copy, or null off either end', () => {
    const order = ['a', 'b', 'c'];
    assert.deepEqual(moveItem(order, 1, -1), ['b', 'a', 'c']);
    assert.deepEqual(moveItem(order, 1, 1), ['a', 'c', 'b']);
    assert.equal(moveItem(order, 0, -1), null);
    assert.equal(moveItem(order, 2, 1), null);
    assert.deepEqual(order, ['a', 'b', 'c'], 'the original is not mutated');
});

test('orderable lists reorder from the keyboard, sync to Livewire and announce the move', () => {
    const synced = [];
    const list = orderable({ wireField: 'formData.rank', options: { a: 'Alpha', b: 'Beta', c: 'Gamma' } });
    list.$wire = { get: () => null, set: (field, value) => synced.push([field, [...value]]) };
    list.$nextTick = (fn) => fn();
    const rows = ['a', 'b', 'c'].map((key) => ({ dataset: { key }, focus() { focused.push(key); } }));
    list.$el = list.listEl = { querySelectorAll: () => rows };
    const focused = [];
    globalThis.document = { activeElement: null };
    const realSetTimeout = globalThis.setTimeout;
    globalThis.setTimeout = (fn) => fn();
    list.init();
    assert.deepEqual(list.order, ['a', 'b', 'c']);

    let prevented = 0;
    list.onKey(1, { key: 'ArrowUp', altKey: true, preventDefault: () => prevented++ });
    assert.deepEqual(list.order, ['b', 'a', 'c']);
    assert.deepEqual(synced.at(-1), ['formData.rank', ['b', 'a', 'c']]);
    assert.equal(list.status, 'Beta moved to position 1 of 3');
    assert.deepEqual(focused.filter((k, i) => i === 0), ['b'], 'focus is restored on the moved item');

    list.onKey(0, { key: 'ArrowUp', altKey: true, preventDefault: () => prevented++ });
    assert.deepEqual(list.order, ['b', 'a', 'c'], 'cannot move past the top');

    list.onKey(0, { key: 'ArrowDown', preventDefault: () => prevented++ });
    assert.equal(prevented, 2, 'plain arrows are left for normal navigation');
    assert.equal(synced.length, 1);
    globalThis.setTimeout = realSetTimeout;
});
