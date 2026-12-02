import { test } from 'node:test';
import assert from 'node:assert/strict';
import { observeSortableMotion } from '../../resources/js/components/sortableMotion.js';

test('drag animations follow preference changes and unsubscribe on teardown', () => {
    let callback;
    const media = {
        matches: true,
        addEventListener(type, fn) { assert.equal(type, 'change'); callback = fn; },
        removeEventListener(type, fn) { assert.equal(type, 'change'); assert.equal(fn, callback); callback = null; },
    };
    globalThis.window = { matchMedia: () => media };
    const values = [[], []];
    const sortables = values.map(value => ({ option(key, duration) { assert.equal(key, 'animation'); value.push(duration); } }));
    const stop = observeSortableMotion(sortables);
    assert.deepEqual(values, [[0], [0]]);
    media.matches = false;
    callback();
    assert.deepEqual(values, [[0, 150], [0, 150]]);
    media.matches = true;
    callback();
    assert.deepEqual(values, [[0, 150, 0], [0, 150, 0]]);
    stop();
    assert.equal(callback, null);
});

test('without matchMedia the existing duration is retained', () => {
    globalThis.window = {};
    let duration;
    const stop = observeSortableMotion([{ option(key, value) { duration = value; } }]);
    assert.equal(duration, 150);
    stop();
});
