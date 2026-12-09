import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectDualListbox, normalizeTransferOptions } from '../../resources/js/components/architectDualListbox.js';

const options = { editor: 'Editor', admin: 'Admin', viewer: 'Viewer', owner: 'Owner' };
const labels = { summary: ':shown of :total', added: ':count added', removed: ':count removed' };

function key(name, extra = {}) {
    return { key: name, preventDefault() {}, ...extra };
}

test('double-click transfers only that option in either direction and keeps selection order', () => {
    const c = architectDualListbox({ value: ['viewer'], options, labels });
    const [editor, admin] = c.items('available');
    c.toggleHighlight('available', admin);
    c.transfer('available', [editor.key]);
    assert.deepEqual(c.value, ['viewer', 'editor']);
    assert.deepEqual(c.panes.available.highlighted, ['admin']);
    assert.equal(c.announcement, '1 added');
    c.transfer('selected', ['editor']);
    assert.deepEqual(c.value, ['viewer']);
    c.moveHighlighted('available');
    assert.deepEqual(c.value, ['viewer', 'admin']);
    assert.deepEqual(c.panes.available.highlighted, []);
});

test('search, paging and move-all operate on matching items while locked items stay put', () => {
    const many = Object.fromEntries(Array.from({ length: 120 }, (_, index) => [`u${index}`, `User ${index}`]));
    const c = architectDualListbox({ value: [], options: many, descriptions: { u5: 'Manager' }, disabled: ['u1'], pageSize: 50, labels });
    assert.equal(c.items('available').length, 50);
    assert.equal(c.summary('available'), '50 of 120');
    assert.equal(c.hasMore('available'), true);
    c.showMore('available');
    assert.equal(c.items('available').length, 100);
    c.search('available', 'manager');
    assert.deepEqual(c.items('available').map((option) => option.key), ['u5']);
    assert.equal(c.panes.available.pages, 1);
    c.search('available', 'User 1');
    c.moveAll('available');
    assert.equal(c.value.includes('u1'), false);
    assert.equal(c.value.length, 30);
    c.toggleHighlight('available', c.items('available').find((option) => option.key === 'u1'));
    assert.deepEqual(c.panes.available.highlighted, []);
});

test('keyboard moves the active option, toggles with Space and transfers with Enter', () => {
    const c = architectDualListbox({ value: [], options, labels });
    c.onKeydown(key('ArrowDown'), 'available');
    c.onKeydown(key('ArrowDown'), 'available');
    assert.equal(c.panes.available.active, 1);
    c.onKeydown(key(' '), 'available');
    assert.deepEqual(c.panes.available.highlighted, ['admin']);
    c.onKeydown(key('End'), 'available');
    c.onKeydown(key(' '), 'available');
    c.onKeydown(key('Enter'), 'available');
    assert.deepEqual(c.value, ['admin', 'owner']);
    c.onKeydown(key('Home'), 'selected');
    c.onKeydown(key('Enter'), 'selected');
    assert.deepEqual(c.value, ['owner']);
    c.onKeydown(key('a', { ctrlKey: true }), 'available');
    assert.deepEqual(c.panes.available.highlighted, ['editor', 'admin', 'viewer']);
});

test('unknown stored keys remain visible in the selected pane rather than disappearing', () => {
    const c = architectDualListbox({ value: ['retired'], options, labels });
    assert.deepEqual(c.items('selected').map((option) => option.label), ['retired']);
    assert.deepEqual(normalizeTransferOptions({ 1: 'One' }, { 1: 'First' }, [1]), [{ key: '1', label: 'One', description: 'First', disabled: true }]);
});
