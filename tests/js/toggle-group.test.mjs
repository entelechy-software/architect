import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectToggleGroupFocus, architectToggleGroupPress } from '../../resources/js/components/architectToggleGroup.js';

test('a single group replaces its choice and clears when the pressed item is pressed again', () => {
    assert.equal(architectToggleGroupPress(null, 'a', 'single'), 'a');
    assert.equal(architectToggleGroupPress('a', 'b', 'single'), 'b');
    assert.equal(architectToggleGroupPress('a', 'a', 'single'), null);
});

test('a required single group always keeps one pressed', () => {
    assert.equal(architectToggleGroupPress('a', 'a', 'single', { required: true }), 'a');
});

test('a multiple group toggles items and keeps the order of the items', () => {
    const order = ['bold', 'italic', 'underline'];
    let value = [];
    value = architectToggleGroupPress(value, 'underline', 'multiple', { order });
    value = architectToggleGroupPress(value, 'bold', 'multiple', { order });
    assert.deepEqual(value, ['bold', 'underline']);
    assert.deepEqual(architectToggleGroupPress(value, 'bold', 'multiple', { order }), ['underline']);
});

test('a required multiple group keeps its last pressed item', () => {
    assert.deepEqual(architectToggleGroupPress(['bold'], 'bold', 'multiple', { required: true }), ['bold']);
    assert.deepEqual(architectToggleGroupPress(['bold', 'italic'], 'bold', 'multiple', { required: true }), ['italic']);
});

test('arrow keys move focus and wrap; they follow the text direction', () => {
    assert.equal(architectToggleGroupFocus('ArrowRight', 0, 3), 1);
    assert.equal(architectToggleGroupFocus('ArrowRight', 2, 3), 0);
    assert.equal(architectToggleGroupFocus('ArrowLeft', 0, 3), 2);
    assert.equal(architectToggleGroupFocus('ArrowRight', 0, 3, true), 2);
    assert.equal(architectToggleGroupFocus('Home', 2, 3), 0);
    assert.equal(architectToggleGroupFocus('End', 0, 3), 2);
    assert.equal(architectToggleGroupFocus('a', 0, 3), null);
    assert.equal(architectToggleGroupFocus('ArrowRight', 0, 0), null);
});
