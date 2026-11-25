import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectRepeaterMove(');
const end = source.indexOf('\n/**\n * Backs TagsInput');
const factory = new Function(`${source.slice(start, end)}; return architectRowRepeater;`)();

test('a nested repeater creates its list on the parent row when missing', () => {
    const row = {};
    factory({ row, key: 'parts' }).init();

    assert.deepEqual(row.parts, []);
});

test('adding and removing edit the parent row, honouring defaults and limits', () => {
    const row = { parts: [] };
    const nested = factory({ row, key: 'parts', minItems: 1, maxItems: 2, rowDefaults: { sku: null } });
    nested.init();

    assert.deepEqual(row.parts, [{ sku: null }], 'the minimum row is created on init');

    nested.add({ sku: 'A' });
    nested.add();
    assert.deepEqual(row.parts, [{ sku: null }, { sku: 'A' }]);
    assert.equal(nested.items.length, 2);

    nested.remove(0);
    nested.remove(0);
    assert.deepEqual(row.parts, [{ sku: 'A' }], 'minItems keeps the last row');
});

test('a non-array value is treated as an empty list', () => {
    const nested = factory({ row: { parts: null }, key: 'parts' });
    assert.deepEqual(nested.items, []);
});

test('nested repeaters seed their minimum, move and duplicate rows on the parent row', () => {
    const row = {};
    const nested = factory({ row, key: 'parts', minItems: 2, rowDefaults: { sku: null } });
    nested.$nextTick = (fn) => fn();
    nested.$root = { querySelectorAll: () => [] };
    nested.init();

    assert.equal(row.parts.length, 2);

    row.parts[1].sku = 'B';
    nested.move(1, -1);
    assert.deepEqual(row.parts.map((p) => p.sku), ['B', null]);

    nested.duplicate(0);
    assert.deepEqual(row.parts.map((p) => p.sku), ['B', 'B', null]);
});
