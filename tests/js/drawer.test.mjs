import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectDrawerAxis, architectDrawerSettle, architectDrawerVisible } from '../../resources/js/components/architectDrawer.js';

test('a short drag springs back to the nearest snap', () => {
    assert.deepEqual(architectDrawerSettle({ size: 400, visible: 300, snaps: [1] }), { action: 'snap', index: 0 });
});

test('dragging most of the way closed dismisses', () => {
    assert.deepEqual(architectDrawerSettle({ size: 400, visible: 150, snaps: [1] }), { action: 'dismiss' });
});

test('a fast fling toward the edge dismisses even from a small drag', () => {
    assert.deepEqual(architectDrawerSettle({ size: 400, visible: 380, snaps: [1], velocity: 1.8 }), { action: 'dismiss' });
});

test('a fling toward open does not dismiss', () => {
    assert.deepEqual(architectDrawerSettle({ size: 400, visible: 200, snaps: [0.4, 1], velocity: -1.5 }), { action: 'snap', index: 1 });
});

test('with several snaps a release settles on the nearest, and only well below the lowest dismisses', () => {
    const snaps = [0.4, 1];
    assert.deepEqual(architectDrawerSettle({ size: 500, visible: 300, snaps }), { action: 'snap', index: 0 });
    assert.deepEqual(architectDrawerSettle({ size: 500, visible: 400, snaps }), { action: 'snap', index: 1 });
    assert.deepEqual(architectDrawerSettle({ size: 500, visible: 90, snaps }), { action: 'dismiss' });
    assert.deepEqual(architectDrawerSettle({ size: 500, visible: 150, snaps }), { action: 'snap', index: 0 });
});

test('a drawer that cannot be dismissed always lands on a snap', () => {
    assert.deepEqual(architectDrawerSettle({ size: 400, visible: 10, snaps: [0.4, 1], dismissible: false }), { action: 'snap', index: 0 });
});

test('visible pixels stay within the panel while dragging', () => {
    assert.equal(architectDrawerVisible(400, 100, 400), 300);
    assert.equal(architectDrawerVisible(400, -50, 400), 400, 'cannot be dragged past fully open');
    assert.equal(architectDrawerVisible(400, 900, 400), 0);
});

test('closing direction follows the edge and the text direction', () => {
    assert.deepEqual(architectDrawerAxis('bottom'), { axis: 'y', sign: 1 });
    assert.deepEqual(architectDrawerAxis('top'), { axis: 'y', sign: -1 });
    assert.deepEqual(architectDrawerAxis('start', false), { axis: 'x', sign: -1 });
    assert.deepEqual(architectDrawerAxis('end', false), { axis: 'x', sign: 1 });
    assert.deepEqual(architectDrawerAxis('start', true), { axis: 'x', sign: 1 });
    assert.deepEqual(architectDrawerAxis('end', true), { axis: 'x', sign: -1 });
});
