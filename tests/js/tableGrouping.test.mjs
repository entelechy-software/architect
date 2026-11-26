import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { registerModuleTable } from '../../resources/js/components/moduleTable.js';

let factory;
let store;

beforeEach(() => {
    store = {};
    globalThis.localStorage = {
        getItem: (k) => (k in store ? store[k] : null),
        setItem: (k, v) => { store[k] = String(v); },
        removeItem: (k) => { delete store[k]; },
    };
    registerModuleTable({ data: (name, fn) => { if (name === 'moduleTable') factory = fn; } });
});

function make(options = {}) {
    const table = factory({ instanceKey: 'k', definitionMd5: 'abc', groupingEnabled: true, ...options });
    table.$root = { querySelectorAll: () => [{ dataset: { archGroupHeader: 'a' } }, { dataset: { archGroupHeader: 'b' } }] };
    return table;
}

test('groups start open unless collapsedByDefault is set', () => {
    assert.equal(make().isGroupCollapsed('a'), false);
    assert.equal(make({ groupsCollapsedByDefault: true }).isGroupCollapsed('a'), true);
});

test('toggling flips a group away from the default and back', () => {
    const t = make();
    t.toggleGroup('a');
    assert.equal(t.isGroupCollapsed('a'), true);
    assert.equal(t.isGroupCollapsed('b'), false);
    t.toggleGroup('a');
    assert.equal(t.isGroupCollapsed('a'), false);
});

test('the choice is remembered in localStorage and read back by a new instance', () => {
    const t = make();
    t.toggleGroup('a');
    assert.equal(store.moduleTable_abc_groupToggles, '["a"]');
    assert.equal(make().isGroupCollapsed('a'), true);
});

test('a numeric key matches its string form', () => {
    const t = make();
    t.toggleGroup(5);
    assert.equal(t.isGroupCollapsed('5'), true);
});

test('collapse-all and expand-all act on every header and respect the default', () => {
    const t = make();
    t.setAllGroups(true);
    assert.equal(t.isGroupCollapsed('a') && t.isGroupCollapsed('b'), true);
    t.setAllGroups(false);
    assert.deepEqual(t.groupToggles, []);

    const d = make({ groupsCollapsedByDefault: true });
    d.setAllGroups(false);
    assert.equal(d.isGroupCollapsed('a') || d.isGroupCollapsed('b'), false);
});

test('a corrupt stored value is ignored', () => {
    store.moduleTable_abc_groupToggles = '{nope';
    assert.deepEqual(make().groupToggles, []);
});

test('grouping off leaves nothing to read from storage', () => {
    store.moduleTable_abc_groupToggles = '["a"]';
    assert.deepEqual(make({ groupingEnabled: false }).groupToggles, []);
});
