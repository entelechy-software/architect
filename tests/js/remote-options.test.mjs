import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectRemoteLoader, architectRemoteNormalise, architectRemoteSafeHref, architectRemoteUrl } from '../../resources/js/components/architectRemoteOptions.js';
import { architectNavigationMenuMove } from '../../resources/js/components/architectNavigationMenu.js';

test('the request URL keeps existing parameters and encodes the query', () => {
    assert.equal(architectRemoteUrl('/api/people?team=a', 'ada & co'), '/api/people?team=a&q=ada+%26+co');
    assert.equal(architectRemoteUrl('/api/people', 'x', 'term'), '/api/people?term=x');
});

test('only safe links survive', () => {
    assert.equal(architectRemoteSafeHref('/profile'), '/profile');
    assert.equal(architectRemoteSafeHref('https://example.com'), 'https://example.com');
    assert.equal(architectRemoteSafeHref('javascript:alert(1)'), null);
    assert.equal(architectRemoteSafeHref('data:text/html,x'), null);
    assert.equal(architectRemoteSafeHref('/a b'), null);
});

test('a response is cleaned: known fields, strings, unique values, capped', () => {
    const options = architectRemoteNormalise({ data: [
        { value: 1, label: 'One', href: 'javascript:x', evil: '<script>', icon: 'fas fa-x', event: 'bad event' },
        { value: '1', label: 'Duplicate' },
        { label: 'No value' },
        'junk',
        { value: 'two', label: 'Two', disabled: true, group: 'G' },
    ] });
    assert.deepEqual(options.map((o) => o.value), ['1', 'two']);
    assert.equal(options[0].href, null);
    assert.equal(options[0].event, null);
    assert.equal('evil' in options[0], false);
    assert.equal(options[1].disabled, true);
    assert.equal(architectRemoteNormalise({ nope: true }), null);
    assert.equal(architectRemoteNormalise(Array.from({ length: 300 }, (_, i) => ({ value: `v${i}`, label: 'x' }))).length, 100);
});

test('a newer request cancels an older one and a failure is reported', async () => {
    const seen = [];
    const fetcher = async (url) => ({ ok: true, json: async () => [{ value: url, label: url }] });
    const loader = architectRemoteLoader({ source: '/s', debounce: 5, fetcher });
    loader.request('a', (state) => seen.push(`a:${state.status}`));
    loader.request('b', (state) => seen.push(`b:${state.status}:${state.options?.[0]?.value ?? ''}`));
    await new Promise((resolve) => setTimeout(resolve, 40));
    assert.deepEqual(seen, ['a:loading', 'b:loading:', 'b:ready:/s?q=b']);

    const failing = architectRemoteLoader({ source: '/s', debounce: 0, fetcher: async () => ({ ok: false }) });
    const states = [];
    failing.request('x', (state) => states.push(state.status));
    await new Promise((resolve) => setTimeout(resolve, 20));
    assert.deepEqual(states, ['loading', 'error']);
});

test('navigation menu arrows wrap and follow text direction', () => {
    assert.equal(architectNavigationMenuMove('ArrowRight', 2, 3, false), 0);
    assert.equal(architectNavigationMenuMove('ArrowLeft', 0, 3, false), 2);
    assert.equal(architectNavigationMenuMove('ArrowRight', 0, 3, true), 2);
    assert.equal(architectNavigationMenuMove('x', 0, 3, false), null);
});
