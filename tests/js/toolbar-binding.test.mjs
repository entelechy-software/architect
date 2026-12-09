import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerArchitectToolbar } from '../../resources/js/components/architectToolbar.js';

test('toolbar listens during restoration and requests table state after local and URL state', async () => {
    let factory;
    let store;
    const listeners = {};
    const calls = [];
    let resume;
    globalThis.window = {
        addEventListener: (name, callback) => { listeners[name] = callback; },
        removeEventListener: (name, callback) => { if (listeners[name] === callback) delete listeners[name]; },
    };
    globalThis.localStorage = { getItem: () => 'stored', setItem() {} };
    globalThis.location = { search: '?query=url', pathname: '/' };
    globalThis.history = { replaceState() {} };
    const Alpine = {
        data: (_name, callback) => { factory = callback; },
        store: (_name, value) => value === undefined ? store : (store = value),
    };
    registerArchitectToolbar(Alpine);
    const toolbar = factory({
        toolbarKey: 'records',
        boundTarget: 'table',
        persistKeys: { 'search.query': 'query' },
        urlPersistKeys: { 'search.query': 'query' },
    });
    toolbar.$wire = {
        call: (name, state) => {
            calls.push([name, state]);
            return name === 'loadFromLocalStorage' ? new Promise((resolve) => { resume = resolve; }) : Promise.resolve();
        },
    };

    const initializing = toolbar.init();
    assert.equal(typeof listeners['architect:toolbar:search-changed'], 'function');
    listeners['architect:toolbar:search-changed']({ detail: { toolbarKey: 'records', itemKey: 'query', value: 'typing' } });
    assert.equal(store.records.searchValues.query, 'typing');
    resume();
    await initializing;
    assert.deepEqual(calls, [
        ['loadFromLocalStorage', { 'search.query': 'stored' }],
        ['loadFromUrl', { 'search.query': 'url' }],
        ['requestBoundState', undefined],
    ]);
    toolbar.destroy();
    assert.deepEqual(listeners, {});
});

test('unmounting during restoration stops the remaining initialization calls', async () => {
    let factory;
    let store;
    let resume;
    const calls = [];
    globalThis.window = { addEventListener() {}, removeEventListener() {} };
    globalThis.localStorage = { getItem: () => 'stored' };
    globalThis.location = { search: '?query=url' };
    registerArchitectToolbar({
        data: (_name, callback) => { factory = callback; },
        store: (_name, value) => value === undefined ? store : (store = value),
    });
    const toolbar = factory({
        toolbarKey: 'records', boundTarget: 'table',
        persistKeys: { 'search.query': 'query' }, urlPersistKeys: { 'search.query': 'query' },
    });
    toolbar.$wire = { call: (name) => { calls.push(name); return new Promise((resolve) => { resume = resolve; }); } };
    const initializing = toolbar.init();
    toolbar.destroy();
    resume();
    await initializing;
    assert.deepEqual(calls, ['loadFromLocalStorage']);
});
