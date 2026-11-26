import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectClone(');
const end = source.indexOf('\n/**\n * Backs TagsInput');
const factory = new Function(`${source.slice(start, end)}; return architectRepeater;`)();

test('a new row starts with every sub-field key so it is never an empty map', () => {
    const repeater = factory({ wireField: 'formData.items', rowDefaults: { name: null, taxable: false } });
    repeater.items = [];

    repeater.add();

    assert.deepEqual(repeater.items, [{ name: null, taxable: false }]);
    assert.ok(!Array.isArray(repeater.items[0]));
    assert.deepEqual(JSON.parse(JSON.stringify(repeater.items)), [{ name: null, taxable: false }]);
});

test('values passed to add() override the defaults (Builder passes its block type)', () => {
    const repeater = factory({ wireField: 'formData.blocks', rowDefaults: { text: null } });
    repeater.items = [];

    repeater.add({ __type: 'heading' });

    assert.deepEqual(repeater.items, [{ text: null, __type: 'heading' }]);
});

test('maxItems still caps the number of rows', () => {
    const repeater = factory({ wireField: 'formData.items', maxItems: 1 });
    repeater.items = [];

    repeater.add();
    repeater.add();

    assert.equal(repeater.items.length, 1);
});

const host = (options = {}, rows = []) => {
    const repeater = factory({ wireField: 'formData.items', rowDefaults: { name: null }, ...options });
    repeater.items = rows;
    repeater.$nextTick = (fn) => fn();
    repeater.$root = { querySelectorAll: () => [] };

    return repeater;
};

test('rows move up and down, and stop at the ends', () => {
    const repeater = host({}, [{ name: 'a' }, { name: 'b' }, { name: 'c' }]);

    repeater.move(2, -1);
    assert.deepEqual(repeater.items.map((r) => r.name), ['a', 'c', 'b']);

    repeater.move(0, -1);
    repeater.move(2, 1);
    assert.deepEqual(repeater.items.map((r) => r.name), ['a', 'c', 'b']);
    assert.equal(repeater.canMove(0, -1), false);
    assert.equal(repeater.canMove(1, 1), true);
});

test('reorderable(false) disables moving', () => {
    const repeater = host({ reorderable: false }, [{ name: 'a' }, { name: 'b' }]);

    repeater.move(1, -1);

    assert.deepEqual(repeater.items.map((r) => r.name), ['a', 'b']);
    assert.equal(repeater.canMove(1, -1), false);
});

test('duplicating inserts an independent copy straight after the row', () => {
    const repeater = host({}, [{ name: 'a', tags: ['x'] }, { name: 'b' }]);

    repeater.duplicate(0);
    repeater.items[1].tags.push('y');

    assert.deepEqual(repeater.items.map((r) => r.name), ['a', 'a', 'b']);
    assert.deepEqual(repeater.items[0].tags, ['x'], 'editing the copy must not touch the original');
});

test('duplicating respects maxItems and duplicable(false)', () => {
    const full = host({ maxItems: 2 }, [{ name: 'a' }, { name: 'b' }]);
    full.duplicate(0);
    assert.equal(full.items.length, 2);
    assert.equal(full.canAdd(), false);
    assert.equal(full.canDuplicate(), false);

    const off = host({ duplicable: false }, [{ name: 'a' }]);
    off.duplicate(0);
    assert.equal(off.items.length, 1);
});

test('minItems rows are created up front and cannot be removed', () => {
    const repeater = host({ minItems: 2 }, [{ name: 'x' }]);

    repeater.seed();
    assert.deepEqual(repeater.items, [{ name: 'x' }, { name: null }]);
    assert.equal(repeater.canRemove(), false);

    repeater.remove(0);
    assert.equal(repeater.items.length, 2);
});

test('row headings fill in the position and sub-field values', () => {
    const repeater = host({ itemLabel: 'Contact {n}: {name}' });

    assert.equal(repeater.rowLabel({ name: 'Ada' }, 0), 'Contact 1: Ada');
    assert.equal(repeater.rowLabel({ name: null }, 1), 'Contact 2:');
    assert.equal(repeater.rowLabel({ name: ['x'] }, 2), 'Contact 3:');
    assert.equal(host({}).rowLabel({ name: 'x' }, 0), '');
});

test('Alt+Arrow moves the row that has focus, but only for keys pressed in that row', () => {
    const repeater = host({}, [{ name: 'a' }, { name: 'b' }]);
    const row = {};
    let prevented = false;
    const press = (key, target) => repeater.onRowKey({ key, altKey: true, target, currentTarget: row, preventDefault: () => { prevented = true; } }, 1);

    press('ArrowUp', { closest: () => ({}) });
    assert.deepEqual(repeater.items.map((r) => r.name), ['a', 'b'], 'a nested row owns that key');

    press('ArrowUp', { closest: () => row });
    assert.deepEqual(repeater.items.map((r) => r.name), ['b', 'a']);
    assert.ok(prevented);

    press('x', { closest: () => row });
});

const sync = new Function(`${source.slice(source.indexOf('function architectClone('), source.indexOf('\n/**\n * Returns a copy of `rows` with the row at `from`'))}; return architectSyncInto;`)();

test('syncing copies only what differs and keeps untouched rows as the same objects', () => {
    const first = { name: 'a', qty: 1 };
    const target = [first, { name: 'b', qty: 2 }];

    sync(target, [{ name: 'a', qty: 1 }, { name: 'b', qty: 9 }]);

    assert.equal(target[0], first, 'an unchanged row keeps its identity');
    assert.deepEqual(target, [{ name: 'a', qty: 1 }, { name: 'b', qty: 9 }]);
});

test('syncing adds, removes and replaces rows and nested lists', () => {
    const target = [{ name: 'a', parts: [{ sku: 'x' }] }];

    sync(target, [{ name: 'a', parts: [{ sku: 'x' }, { sku: 'y' }] }, { name: 'c', parts: [] }]);
    assert.deepEqual(target, [{ name: 'a', parts: [{ sku: 'x' }, { sku: 'y' }] }, { name: 'c', parts: [] }]);

    sync(target, [{ name: 'a', parts: [] }]);
    assert.deepEqual(target, [{ name: 'a', parts: [] }]);
});

test('syncing drops keys the source no longer has and handles a list turning into a map', () => {
    const target = [{ a: 1, b: 2, c: [1] }];

    sync(target, [{ a: 1, c: { k: 'v' } }]);

    assert.deepEqual(target, [{ a: 1, c: { k: 'v' } }]);
});
