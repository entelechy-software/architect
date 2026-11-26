import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectSortable, architectSortableIds, architectSortableKeyTarget, architectSortableRestore } from '../../resources/js/components/architectSortable.js';

// A stand-in list: children are objects with a dataset; the selectors the helpers use are answered directly.
function fakeList(ids, { empty = true } = {}) {
    const children = ids.map((id) => ({ dataset: { sortableId: id, sortableLabel: `Item ${id}` }, matches: () => false, closest: () => null, querySelector: () => null }));
    const emptyRow = empty ? { dataset: {} } : null;
    const list = {
        children,
        emptyRow,
        listeners: {},
        querySelectorAll: () => list.children,
        querySelector: () => list.emptyRow,
        insertBefore(el, ref) {
            list.children = list.children.filter((c) => c !== el);
            const at = ref ? list.children.indexOf(ref) : list.children.length;
            list.children.splice(at === -1 ? list.children.length : at, 0, el);
        },
        addEventListener: (name, fn) => { list.listeners[name] = fn; },
    };
    return list;
}

test('Alt+Up/Down move one place and stop at the ends', () => {
    assert.equal(architectSortableKeyTarget('ArrowUp', 2, 4), 1);
    assert.equal(architectSortableKeyTarget('ArrowUp', 0, 4), null);
    assert.equal(architectSortableKeyTarget('ArrowDown', 2, 4), 3);
    assert.equal(architectSortableKeyTarget('ArrowDown', 3, 4), null);
});

test('Home and End jump to the ends, and do nothing when already there', () => {
    assert.equal(architectSortableKeyTarget('Home', 2, 4), 0);
    assert.equal(architectSortableKeyTarget('Home', 0, 4), null);
    assert.equal(architectSortableKeyTarget('End', 1, 4), 3);
    assert.equal(architectSortableKeyTarget('End', 3, 4), null);
});

test('other keys and a single-item list do nothing', () => {
    assert.equal(architectSortableKeyTarget('Enter', 1, 3), null);
    assert.equal(architectSortableKeyTarget('ArrowDown', 0, 1), null);
});

test('ids are read in on-screen order', () => {
    assert.deepEqual(architectSortableIds(fakeList(['3', '1', '2'])), ['3', '1', '2']);
});

test('restore puts the items back in order and keeps the empty row last', () => {
    const list = fakeList(['1', '2', '3']);
    const [a, b, c] = list.children;
    list.children = [c, a, b];

    architectSortableRestore(list, ['1', '2', '3']);

    assert.deepEqual(list.children.map((el) => el.dataset.sortableId), ['1', '2', '3']);
});

test('restore ignores ids that are no longer in the list', () => {
    const list = fakeList(['1', '2']);

    architectSortableRestore(list, ['2', 'gone', '1']);

    assert.deepEqual(list.children.map((el) => el.dataset.sortableId), ['2', '1']);
});

function mount(options, ids = ['1', '2', '3']) {
    const list = fakeList(ids);
    const status = { textContent: '' };
    const c = architectSortable({ keyDelay: 0, ...options });
    c.$refs = { list, status };
    return { c, list, status };
}

test('a drag that changed the order is sent, and one that did not is not', async () => {
    const sent = [];
    const { c, list } = mount({ disabled: true, onReorder: async (ids) => { sent.push(ids); } });
    c.before = ['1', '2', '3'];
    await c.commit();
    assert.equal(sent.length, 0, 'unchanged');

    c.before = ['1', '2', '3'];
    const [a, b, d] = list.children;
    list.children = [b, d, a];
    await c.commit();
    assert.deepEqual(sent, [['2', '3', '1']]);
});

test('when the server says no, the list goes back and the failure is announced', async () => {
    const { c, list, status } = mount({ disabled: true, onReorder: async () => false, messages: { failed: ':item could not be moved' } });
    c.before = ['1', '2', '3'];
    const [a, b, d] = list.children;
    list.children = [d, a, b];

    await c.commit();

    assert.deepEqual(list.children.map((el) => el.dataset.sortableId), ['1', '2', '3']);
    assert.equal(status.textContent, ' could not be moved');
});

test('after putting the list back it asks for a fresh render', async () => {
    let refreshed = 0;
    const { c, list } = mount({ disabled: true, onReorder: async () => false, onFailed: () => { refreshed++; } });
    c.before = ['1', '2', '3'];
    const [a, b, d] = list.children;
    list.children = [b, a, d];

    await c.commit();

    assert.equal(refreshed, 1);
});

test('a request that throws also puts the list back', async () => {
    const { c, list } = mount({ disabled: true, onReorder: async () => { throw new Error('403'); } });
    c.before = ['1', '2', '3'];
    const [a, b, d] = list.children;
    list.children = [b, a, d];

    await c.commit();

    assert.deepEqual(list.children.map((el) => el.dataset.sortableId), ['1', '2', '3']);
});

test('a destroyed list does not act on a late answer', async () => {
    const { c, list } = mount({ disabled: true, onReorder: async () => false });
    c.before = ['1', '2', '3'];
    const [a, b, d] = list.children;
    list.children = [b, a, d];
    c.destroy();

    await c.commit();

    assert.deepEqual(list.children.map((el) => el.dataset.sortableId), ['2', '1', '3']);
});

test('announce fills in the message template', () => {
    const { c, status } = mount({ disabled: true, messages: { moved: ':item moved to position :position of :total' } });
    c.announce('moved', { item: 'Beta', position: 2, total: 5 });
    assert.equal(status.textContent, 'Beta moved to position 2 of 5');
});
