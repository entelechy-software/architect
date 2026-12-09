import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectPathChoice, normalizePathNodes, pathId, searchPaths, collectPathNodes } from '../../resources/js/components/architectPathChoice.js';

const tree = [
    { key: 'uk', label: 'United Kingdom', children: [
        { key: 'england', label: 'England', children: [{ key: 'leeds', label: 'Leeds' }, { key: 'york', label: 'York', disabled: true }] },
        { key: 'wales', label: 'Wales', lazy: true },
    ] },
    { key: 'fr', label: 'France', icon: 'fa-solid fa-flag', badge: 'EU' },
];

test('nodes are normalised safely and search excludes disabled or unchosen branches', () => {
    const nodes = normalizePathNodes([...tree, { key: 'bad', label: 'Bad', icon: 'x" onclick="y' }, { label: 'No key' }]);
    assert.equal(nodes.length, 3);
    assert.equal(nodes[1].icon, 'fa-solid fa-flag');
    assert.equal(nodes[2].icon, '');
    const cache = collectPathNodes(nodes, []);
    assert.deepEqual(searchPaths(cache, 'e').map((result) => result.path), [['uk', 'england', 'leeds'], ['fr']]);
    assert.deepEqual(searchPaths(cache, 'england', { selectableBranches: true }).map((result) => result.path), [['uk', 'england'], ['uk', 'england', 'leeds']]);
});

test('activating branches opens columns and leaves choose paths, toggling in multiple mode', async () => {
    const c = architectPathChoice({ value: [], tree, multiple: true, labels: { chosen: 'Chosen :path', removed: 'Removed :path' } });
    await c.activate(0, c.columns[0].nodes[0]);
    await c.activate(1, c.columns[1].nodes[0]);
    assert.equal(c.columns.length, 3);
    await c.activate(2, c.columns[2].nodes[1]);
    assert.deepEqual(c.value, []);
    await c.activate(2, c.columns[2].nodes[0]);
    assert.deepEqual(c.value, [['uk', 'england', 'leeds']]);
    assert.equal(c.announcement, 'Chosen United Kingdom / England / Leeds');
    await c.activate(0, c.columns[0].nodes[1]);
    assert.deepEqual(c.value, [['uk', 'england', 'leeds'], ['fr']]);
    c.choose(['fr']);
    assert.deepEqual(c.value, [['uk', 'england', 'leeds']]);
    assert.equal(c.announcement, 'Removed France');
});

test('lazy levels load once with the full parent path and report failures for retry', async () => {
    const previousFetch = globalThis.fetch;
    const previousWindow = globalThis.window;
    globalThis.window = { location: { href: 'https://example.test/form' } };
    const urls = [];
    let fail = true;
    globalThis.fetch = async (url) => {
        urls.push(String(url));
        return fail ? { ok: false, status: 500 } : { ok: true, json: async () => ({ results: [{ key: 'cardiff', label: 'Cardiff' }] }) };
    };
    try {
        const c = architectPathChoice({ value: null, tree, childrenUrl: '/children', labels: { error: 'Failed', loaded: ':count loaded' } });
        await c.activate(0, c.columns[0].nodes[0]);
        await c.activate(1, c.columns[1].nodes[1]);
        assert.equal(c.columns[2].state, 'error');
        assert.equal(c.announcement, 'Failed');
        fail = false;
        await c.retry(['uk', 'wales']);
        assert.equal(c.columns[2].state, null);
        assert.deepEqual(c.columns[2].nodes.map((node) => node.key), ['cardiff']);
        assert.match(urls[1], /parent=wales&path%5B%5D=uk&path%5B%5D=wales/);
        await c.activate(2, c.columns[2].nodes[0]);
        assert.deepEqual(c.value, ['uk', 'wales', 'cardiff']);
        assert.equal(c.labelFor(['uk', 'wales', 'cardiff']), 'United Kingdom / Wales / Cardiff');
        c.clear();
        assert.equal(c.value, null);
    } finally {
        globalThis.fetch = previousFetch;
        globalThis.window = previousWindow;
    }
});

test('stored labels from the server describe lazy selections before they are loaded', () => {
    const c = architectPathChoice({ value: ['uk', 'wales', 'cardiff'], tree, selectedLabels: { [pathId(['uk', 'wales', 'cardiff'])]: ['UK', 'Wales', 'Cardiff'] } });
    assert.equal(c.labelFor(c.paths[0]), 'UK / Wales / Cardiff');
});
