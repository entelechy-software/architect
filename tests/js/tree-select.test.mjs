import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectTreeSelect, normalizeTree, searchTree, selectionFromValue, toggleSelection, valueFromSelection, visibleRows, findNode } from '../../resources/js/components/architectTreeSelect.js';

const raw = [
    { key: 'eng', label: 'Engineering', children: [
        { key: 'web', label: 'Web' },
        { key: 'api', label: 'API' },
        { key: 'ops', label: 'Ops', disabled: true, children: [{ key: 'sre', label: 'SRE' }] },
    ] },
    { key: 'sales', label: 'Sales' },
];
const tree = normalizeTree(raw);

test('strategies store leaves, highest complete parents or every complete node', () => {
    const all = selectionFromValue(tree, ['eng', 'sales']);
    assert.deepEqual([...all].sort(), ['api', 'sales', 'sre', 'web']);
    assert.deepEqual(valueFromSelection(tree, all, 'child'), ['web', 'api', 'sre', 'sales']);
    assert.deepEqual(valueFromSelection(tree, all, 'parent'), ['eng', 'sales']);
    assert.deepEqual(valueFromSelection(tree, all, 'all'), ['eng', 'web', 'api', 'ops', 'sre', 'sales']);
    const partial = selectionFromValue(tree, ['web']);
    assert.deepEqual(valueFromSelection(tree, partial, 'parent'), ['web']);
});

test('toggling skips locked descendants and disabled nodes inherit to children', () => {
    assert.equal(findNode(tree, 'sre').disabled, true);
    const checked = toggleSelection(findNode(tree, 'eng'), new Set());
    assert.deepEqual([...checked].sort(), ['api', 'web']);
    assert.deepEqual(toggleSelection(findNode(tree, 'ops'), checked), checked);
    assert.deepEqual([...toggleSelection(findNode(tree, 'eng'), new Set(['web', 'api', 'sre']))], ['sre']);
});

test('search reveals matching nodes with their ancestors and rows expose tree positions', () => {
    const search = searchTree(tree, 'sr');
    assert.deepEqual([...search.visible].sort(), ['eng', 'ops', 'sre']);
    const rows = visibleRows(tree, new Set(), search);
    assert.deepEqual(rows.map((row) => [row.node.key, row.level, row.posinset, row.setsize, row.open]), [['eng', 1, 1, 1, true], ['ops', 2, 1, 1, true], ['sre', 3, 1, 1, false]]);
    assert.deepEqual(visibleRows(tree, new Set()).map((row) => row.node.key), ['eng', 'sales']);
});

function key(name, extra = {}) {
    return { key: name, preventDefault() {}, target: {}, ...extra };
}

test('single mode keeps a string value and branches only expand unless selectable', () => {
    const previous = globalThis.getComputedStyle;
    globalThis.getComputedStyle = () => ({ direction: 'ltr' });
    try {
        const c = architectTreeSelect({ value: 'api', tree: raw, labels: { selected: ':label selected' } });
        c.focusRow = (target) => { c.focusKey = target; };
        c.init();
        assert.equal(c.expanded.has('eng'), true);
        assert.equal(c.activeKey, 'api');
        c.activate(findNode(c.nodes, 'eng'));
        assert.equal(c.value, 'api');
        assert.equal(c.expanded.has('eng'), false);
        c.onKeydown(key('ArrowRight'), c.rows[0]);
        assert.equal(c.expanded.has('eng'), true);
        c.onKeydown(key('ArrowDown'), c.rows[0]);
        assert.equal(c.focusKey, 'web');
        c.onKeydown(key('Enter'), c.rows[1]);
        assert.equal(c.value, 'web');
        assert.equal(c.announcement, 'Web selected');
        c.onKeydown(key('ArrowLeft'), c.rows[1]);
        assert.equal(c.focusKey, 'eng');
        c.clear();
        assert.equal(c.value, null);
    } finally {
        globalThis.getComputedStyle = previous;
    }
});

test('multiple mode writes the strategy value and keeps locked items when cleared', () => {
    const c = architectTreeSelect({ value: ['sre'], tree: raw, multiple: true, strategy: 'parent' });
    c.init();
    assert.equal(c.checked(findNode(c.nodes, 'eng')), 'mixed');
    c.activate(findNode(c.nodes, 'eng'));
    assert.deepEqual(c.value, ['eng']);
    c.clear();
    assert.deepEqual(c.value, ['ops']);
});
