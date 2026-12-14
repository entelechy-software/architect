import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectFocusWhenReady } from '../../resources/js/components/architectFocus.js';

// A stand-in for an element that cannot take focus until it has been "shown", as in WebKit right after x-show.
const element = (readyAfter) => {
    const el = { calls: 0, focus() { this.calls++; if (this.calls > readyAfter) globalThis.document.activeElement = this; } };

    return el;
};

test('focus is retried on later frames until it lands', async () => {
    globalThis.document = { activeElement: null };
    const el = element(2);
    architectFocusWhenReady(() => el, 8);
    await new Promise((resolve) => setTimeout(resolve, 120));
    assert.equal(globalThis.document.activeElement, el);
    assert.equal(el.calls, 3, 'stops trying once focus has landed');
});

test('an element that appears later is found, and a missing one gives up quietly', async () => {
    globalThis.document = { activeElement: null };
    let el = null;
    architectFocusWhenReady(() => el, 8);
    setTimeout(() => { el = element(0); }, 40);
    await new Promise((resolve) => setTimeout(resolve, 200));
    assert.equal(globalThis.document.activeElement, el);

    architectFocusWhenReady(() => null, 2);
    await new Promise((resolve) => setTimeout(resolve, 80));
});

test('it stops after the attempts run out', async () => {
    globalThis.document = { activeElement: null };
    const el = element(99);
    architectFocusWhenReady(() => el, 3);
    await new Promise((resolve) => setTimeout(resolve, 200));
    assert.equal(el.calls, 4);
});
