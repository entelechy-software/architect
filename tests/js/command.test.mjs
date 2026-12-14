import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectCommandFilter, architectCommandGroups, architectCommandMove, architectCommandScore } from '../../resources/js/components/architectCommand.js';

const items = [
    { value: 'a', label: 'New file', keywords: 'create', group: 'File' },
    { value: 'b', label: 'Open recent', group: 'File' },
    { value: 'c', label: 'Find in files', keywords: 'search grep', group: 'Edit' },
    { value: 'd', label: 'Toggle theme' },
];

test('a label start scores above a word start, above anywhere, above a keyword', () => {
    assert.ok(architectCommandScore('new', 'New file') > architectCommandScore('file', 'New file'));
    assert.ok(architectCommandScore('file', 'New file') > architectCommandScore('ile', 'New file'));
    assert.ok(architectCommandScore('ile', 'New file') > architectCommandScore('create', 'New file', 'create'));
    assert.equal(architectCommandScore('zzz', 'New file', 'create'), 0);
});

test('every word of the query must match', () => {
    assert.ok(architectCommandScore('new file', 'New file') > 0);
    assert.equal(architectCommandScore('new zzz', 'New file'), 0);
});

test('an empty query keeps every option in order and a query ranks the best first', () => {
    assert.deepEqual(architectCommandFilter(items, '').map((i) => i.value), ['a', 'b', 'c', 'd']);
    assert.deepEqual(architectCommandFilter(items, 'grep').map((i) => i.value), ['c'], 'keywords are searched');
    assert.equal(architectCommandFilter(items, 'fi')[0].value, 'c', 'a label start beats a word start');
    assert.deepEqual(architectCommandFilter(items, 'file').map((i) => i.value), ['a', 'c'], 'equal scores keep the original order');
    assert.deepEqual(architectCommandFilter(items, 'zzz'), []);
});

test('groups keep first appearance order with ungrouped options first', () => {
    const groups = architectCommandGroups(items);
    assert.deepEqual(groups.map((g) => g.label), ['', 'File', 'Edit']);
    assert.deepEqual(groups[1].items.map((i) => i.value), ['a', 'b']);
});

test('the highlight moves among enabled options only and wraps', () => {
    const enabled = [true, false, true, true];
    assert.equal(architectCommandMove('ArrowDown', 0, enabled), 2);
    assert.equal(architectCommandMove('ArrowDown', 3, enabled), 0);
    assert.equal(architectCommandMove('ArrowUp', 0, enabled), 3);
    assert.equal(architectCommandMove('Home', 3, enabled), 0);
    assert.equal(architectCommandMove('End', 0, enabled), 3);
    assert.equal(architectCommandMove('ArrowDown', -1, enabled), 0);
    assert.equal(architectCommandMove('ArrowDown', 0, [false, false]), -1);
});
