import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectTreeKey, architectTreeTypeahead, architectTreeVisibility, architectTreeview } from '../../resources/js/components/architectTreeview.js';

// Electronics > (Phones > Android, Laptops), Books
const labels = ['Electronics', 'Phones', 'Android', 'Laptops', 'Books'];
const levels = [1, 2, 3, 2, 1];

test('rows under a collapsed ancestor are hidden', () => {
    assert.deepEqual(architectTreeVisibility(levels, [false, false, null, null, null]), [true, false, false, false, true]);
});

test('opening a branch shows its children, but not those of a closed child', () => {
    assert.deepEqual(architectTreeVisibility(levels, [true, false, null, null, null]), [true, true, false, true, true]);
    assert.deepEqual(architectTreeVisibility(levels, [true, true, null, null, null]), [true, true, true, true, true]);
});

test('a closed root hides everything beneath it even if a child is marked open', () => {
    assert.deepEqual(architectTreeVisibility(levels, [false, true, null, null, null]), [true, false, false, false, true]);
});

test('leaves and an empty tree are fine', () => {
    assert.deepEqual(architectTreeVisibility([1, 1], [null, null]), [true, true]);
    assert.deepEqual(architectTreeVisibility([], []), []);
});

const key = (k, index, expanded, visible) => architectTreeKey(k, index, levels, expanded, visible);
const closed = [false, false, null, null, null];
const phonesOpen = [true, true, null, null, null];

test('Up and Down move through the visible rows only', () => {
    assert.deepEqual(key('ArrowDown', 0, closed, [0, 4]), { type: 'focus', index: 4 });
    assert.deepEqual(key('ArrowUp', 4, closed, [0, 4]), { type: 'focus', index: 0 });
    assert.equal(key('ArrowUp', 0, closed, [0, 4]), null);
    assert.equal(key('ArrowDown', 4, closed, [0, 4]), null);
});

test('Home and End go to the first and last visible row', () => {
    assert.deepEqual(key('Home', 3, phonesOpen, [0, 1, 2, 3, 4]), { type: 'focus', index: 0 });
    assert.deepEqual(key('End', 0, phonesOpen, [0, 1, 2, 3, 4]), { type: 'focus', index: 4 });
});

test('Right opens a closed branch, then steps into it, and does nothing on a leaf', () => {
    assert.deepEqual(key('ArrowRight', 0, closed, [0, 4]), { type: 'expand' });
    assert.deepEqual(key('ArrowRight', 0, phonesOpen, [0, 1, 2, 3, 4]), { type: 'focus', index: 1 });
    assert.equal(key('ArrowRight', 2, phonesOpen, [0, 1, 2, 3, 4]), null);
});

test('Left closes an open branch, otherwise moves to the parent', () => {
    assert.deepEqual(key('ArrowLeft', 0, phonesOpen, [0, 1, 2, 3, 4]), { type: 'collapse' });
    assert.deepEqual(key('ArrowLeft', 2, phonesOpen, [0, 1, 2, 3, 4]), { type: 'focus', index: 1 });
    assert.deepEqual(key('ArrowLeft', 3, phonesOpen, [0, 1, 2, 3, 4]), { type: 'focus', index: 0 });
    assert.equal(key('ArrowLeft', 4, phonesOpen, [0, 1, 2, 3, 4]), null, 'a root has no parent');
});

test('Enter and Space choose, * opens the siblings, other keys are ignored', () => {
    assert.deepEqual(key('Enter', 1, phonesOpen, [0, 1, 2, 3, 4]), { type: 'select' });
    assert.deepEqual(key(' ', 1, phonesOpen, [0, 1, 2, 3, 4]), { type: 'select' });
    assert.deepEqual(key('*', 0, closed, [0, 4]), { type: 'expandSiblings' });
    assert.equal(key('Tab', 0, closed, [0, 4]), null);
});

test('a row that is not visible gets no keyboard action', () => {
    assert.equal(key('ArrowDown', 2, closed, [0, 4]), null);
});

test('type-ahead finds the next visible label starting with the typed text', () => {
    const visible = [0, 1, 3, 4];
    assert.equal(architectTreeTypeahead(labels, visible, 0, 'b'), 4);
    assert.equal(architectTreeTypeahead(labels, visible, 4, 'e'), 0, 'wraps round');
    assert.equal(architectTreeTypeahead(labels, visible, 0, 'la'), 3);
    assert.equal(architectTreeTypeahead(labels, visible, 0, 'zzz'), null);
    assert.equal(architectTreeTypeahead(labels, visible, 0, ''), null);
});

test('type-ahead skips rows that are not visible', () => {
    assert.equal(architectTreeTypeahead(labels, [0, 4], 0, 'a'), null, 'Android is hidden');
});

test('typing the same letter again cycles through the rows that start with it', () => {
    const l = ['Apple', 'Avocado', 'Banana'];
    assert.equal(architectTreeTypeahead(l, [0, 1, 2], 0, 'a'), 1);
    assert.equal(architectTreeTypeahead(l, [0, 1, 2], 1, 'aa'), 0);
});

// A minimal row/tree double for the component.
globalThis.document = { activeElement: null };
function fakeTree() {
    const rows = labels.map((label, i) => {
        const attrs = { 'aria-level': String(levels[i]), tabindex: i === 0 ? '0' : '-1', 'aria-selected': 'false' };
        if (i === 0 || i === 1) attrs['aria-expanded'] = 'false';
        const row = {
            attrs,
            hidden: false,
            dataset: { treeId: String(i + 1), treeLabel: label },
            getAttribute: (n) => attrs[n] ?? null,
            setAttribute: (n, v) => { attrs[n] = String(v); },
            hasAttribute: (n) => n in attrs,
            get tabIndex() { return Number(attrs.tabindex); },
            focus() { row.focused = true; },
            contains: () => false,
        };
        return row;
    });
    rows[1].dataset.treeParent = '1';
    rows[2].dataset.treeParent = '2';
    rows[3].dataset.treeParent = '1';

    return { rows, querySelectorAll: () => rows, addEventListener() {}, querySelector: () => null };
}

function mount(options = {}) {
    const tree = fakeTree();
    const c = architectTreeview(options);
    c.$refs = { tree, status: { textContent: '' } };
    c.tree = tree;
    c.refresh();

    return { c, tree };
}

const hiddenFlags = (tree) => tree.rows.map((r) => r.hidden);

test('refresh hides the rows under closed branches', () => {
    const { tree } = mount();

    assert.deepEqual(hiddenFlags(tree), [false, true, true, true, false]);
});

test('refresh announces the translated count of visible nodes', () => {
    const { c, tree } = mount({ messages: { count: ':count visible nodes' } });

    assert.equal(c.$refs.status.textContent, '2 visible nodes');
    c.setExpanded(tree.rows[0], true);
    assert.equal(c.$refs.status.textContent, '4 visible nodes');
    c.setExpanded(tree.rows[1], true);
    assert.equal(c.$refs.status.textContent, '5 visible nodes');
    c.collapseAll();
    assert.equal(c.$refs.status.textContent, '2 visible nodes');
});

test('an empty tree announces the translated empty message', () => {
    const status = { textContent: '' };
    const c = architectTreeview({ messages: { empty: 'Nothing to show.' } });
    c.$refs = { tree: null, status };

    c.init();

    assert.equal(status.textContent, 'Nothing to show.');
});

test('expanding and collapsing a branch shows and hides its rows', () => {
    const { c, tree } = mount();

    c.setExpanded(tree.rows[0], true);
    assert.deepEqual(hiddenFlags(tree), [false, false, true, false, false]);

    c.setExpanded(tree.rows[1], true);
    assert.deepEqual(hiddenFlags(tree), [false, false, false, false, false]);

    c.setExpanded(tree.rows[0], false);
    assert.deepEqual(hiddenFlags(tree), [false, true, true, true, false]);
});

test('setExpanded ignores a leaf', () => {
    const { c, tree } = mount();

    c.setExpanded(tree.rows[4], true);

    assert.equal(tree.rows[4].hasAttribute('aria-expanded'), false);
});

test('expand all and collapse all', () => {
    const { c, tree } = mount();

    c.expandAll();
    assert.deepEqual(hiddenFlags(tree), [false, false, false, false, false]);

    c.collapseAll();
    assert.deepEqual(hiddenFlags(tree), [false, true, true, true, false]);
});

test('choosing a node marks only it selected, focuses it and announces to the page and the server', () => {
    const events = [];
    const served = [];
    globalThis.window = { dispatchEvent: (e) => events.push(e), };
    globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init.detail; } };
    const { c, tree } = mount({ name: 'cats', serverSelect: true, onSelect: (id) => served.push(id) });
    c.setExpanded(tree.rows[0], true);

    c.select(tree.rows[1]);

    assert.deepEqual(tree.rows.map((r) => r.getAttribute('aria-selected')), ['false', 'true', 'false', 'false', 'false']);
    assert.equal(tree.rows[1].focused, true);
    assert.equal(tree.rows[1].tabIndex, 0);
    assert.equal(tree.rows[0].tabIndex, -1);
    assert.deepEqual(served, ['2']);
    assert.deepEqual(events.map((e) => [e.type, e.detail]), [['architect:treeview:select', { id: '2', name: 'cats', label: 'Phones' }]]);
});

test('without a server callback choosing a node does not call the server', () => {
    globalThis.window = { dispatchEvent() {} };
    globalThis.CustomEvent = class { constructor(type, init) { this.detail = init.detail; } };
    const served = [];
    const { c, tree } = mount({ serverSelect: false, onSelect: (id) => served.push(id) });

    c.select(tree.rows[0]);

    assert.deepEqual(served, []);
});

test('the tab stop moves to a visible row when its row gets hidden', () => {
    const { c, tree } = mount();
    c.setExpanded(tree.rows[0], true);
    c.focusRow(tree.rows[2]);
    assert.equal(tree.rows[2].tabIndex, 0);

    c.setExpanded(tree.rows[0], false);

    const stops = tree.rows.filter((r) => r.tabIndex === 0);
    assert.equal(stops.length, 1);
    assert.equal(stops[0].hidden, false);
});
