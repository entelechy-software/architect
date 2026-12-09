import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectSuggestText, createRequestGate, filterSuggestions, normalizeSuggestions } from '../../resources/js/components/architectSuggestText.js';

const labels = { loading: 'Loading', error: 'Unavailable', empty: 'None', count: ':count available' };

function component(options) {
    const instance = architectSuggestText({ value: null, labels, debounce: 0, ...options });
    instance.$refs = { input: { focus() {} } };
    return instance;
}

test('normalises strings, objects and wrapped results while dropping unusable entries', () => {
    assert.deepEqual(normalizeSuggestions({ results: ['Leeds', { value: 'york', label: 'York', description: 'North' }, { label: '' }, null, 4] }), [
        { value: 'Leeds', label: 'Leeds', description: '' },
        { value: 'york', label: 'York', description: 'North' },
        { value: '4', label: '4', description: '' },
    ]);
    assert.deepEqual(filterSuggestions(normalizeSuggestions(['Leeds', 'London', 'Bath']), 'l', 1), [{ value: 'Leeds', label: 'Leeds', description: '' }]);
});

test('the request gate only accepts the latest request and aborts the previous one', () => {
    const gate = createRequestGate();
    const first = gate.next();
    const second = gate.next();
    assert.equal(first.signal.aborted, true);
    assert.equal(gate.isCurrent(first.id), false);
    assert.equal(gate.isCurrent(second.id), true);
    gate.cancel();
    assert.equal(gate.isCurrent(second.id), false);
});

test('local suggestions keep free text, navigate with wrapping and choose with Enter', () => {
    const c = component({ suggestions: ['Leeds', 'London'] });
    c.onInput('Lo');
    assert.equal(c.value, 'Lo');
    assert.deepEqual(c.items.map((item) => item.value), ['London']);
    c.onInput('Le');
    c.onInput('L');
    c.move(-1);
    assert.equal(c.activeIndex, 1);
    c.move(1);
    assert.equal(c.activeIndex, 0);
    let prevented = false;
    c.onEnter({ preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(c.value, 'Leeds');
    assert.equal(c.open, false);

    c.onInput('Unlisted place');
    assert.equal(c.state, 'empty');
    assert.equal(c.message, 'None');
    c.onEnter({ preventDefault: () => assert.fail('Enter must submit free text') });
    assert.equal(c.value, 'Unlisted place');
    c.clear();
    assert.equal(c.value, null);
});

test('remote responses that arrive out of order cannot replace newer results, and failures keep the text', async () => {
    const previousFetch = globalThis.fetch;
    const previousWindow = globalThis.window;
    globalThis.window = { location: { href: 'https://example.test/form' } };
    const pending = [];
    globalThis.fetch = (url, { signal }) => new Promise((resolve, reject) => pending.push({ url: String(url), signal, resolve, reject }));
    try {
        const c = component({ sourceUrl: '/places' });
        const slow = c.load('le');
        const fast = c.load('lee');
        assert.equal(c.state, 'loading');
        assert.match(pending[1].url, /q=lee/);
        pending[1].resolve({ ok: true, json: async () => ['Leeds'] });
        await fast;
        pending[0].resolve({ ok: true, json: async () => ['Leicester'] });
        await slow;
        assert.deepEqual(c.items.map((item) => item.value), ['Leeds']);
        assert.equal(c.message, '1 available');

        c.value = 'Leeds typed';
        const failing = c.load('x');
        pending[2].resolve({ ok: false, status: 500, json: async () => [] });
        await failing;
        assert.equal(c.state, 'error');
        assert.equal(c.message, 'Unavailable');
        assert.equal(c.value, 'Leeds typed');
    } finally {
        globalThis.fetch = previousFetch;
        globalThis.window = previousWindow;
    }
});

test('Escape closes an open list without clearing the text and below the minimum nothing is requested', () => {
    const c = component({ suggestions: ['Leeds'], minChars: 2 });
    c.onInput('L');
    assert.equal(c.open, false);
    c.onInput('Le');
    let prevented = false;
    c.onEscape({ preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(c.open, false);
    assert.equal(c.value, 'Le');
});
