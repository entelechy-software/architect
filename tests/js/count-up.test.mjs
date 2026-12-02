import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectCountUp } from '../../resources/js/components/architectCountUp.js';

function setup(reduced = false) {
    const callbacks = new Map();
    let id = 0;
    let listener;
    const media = {
        matches: reduced,
        addEventListener(type, fn) { listener = fn; },
        removeEventListener(type, fn) { if (listener === fn) listener = null; },
    };
    globalThis.window = { matchMedia: () => media };
    globalThis.requestAnimationFrame = fn => { callbacks.set(++id, fn); return id; };
    globalThis.cancelAnimationFrame = frame => callbacks.delete(frame);
    const component = architectCountUp(1234.5);
    component.init();
    return {
        component,
        callbacks,
        change(value) { media.matches = value; listener?.(); },
        step(time) { const [frame, fn] = callbacks.entries().next().value; callbacks.delete(frame); fn(time); },
        hasListener() { return Boolean(listener); },
    };
}

test('reduced motion presents the final value without scheduling animation', () => {
    const { component, callbacks } = setup(true);
    assert.equal(component.n, 1234.5);
    assert.equal(callbacks.size, 0);
    component.destroy();
});

test('normal motion ends at the exact fractional value', () => {
    const { component, callbacks, step } = setup();
    assert.equal(component.n, 0);
    step(100);
    step(500);
    assert.equal(component.n, 617);
    step(900);
    assert.equal(component.n, 1234.5);
    assert.equal(callbacks.size, 0);
    component.destroy();
});

test('enabling reduced motion finishes immediately and removes the pending frame', () => {
    const { component, callbacks, step, change, hasListener } = setup();
    step(100);
    change(true);
    assert.equal(component.n, 1234.5);
    assert.equal(callbacks.size, 0);
    change(false);
    assert.equal(callbacks.size, 0);
    component.destroy();
    assert.equal(hasListener(), false);
});

test('destroying a running animation removes its frame and listener', () => {
    const { component, callbacks, hasListener } = setup();
    component.destroy();
    assert.equal(callbacks.size, 0);
    assert.equal(hasListener(), false);
});
