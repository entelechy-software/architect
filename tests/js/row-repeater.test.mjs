import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectRowRepeater(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectRowRepeater;`)();

test('a nested repeater creates its list on the parent row when missing', () => {
    const row = {};
    factory({ row, key: 'parts' }).init();

    assert.deepEqual(row.parts, []);
});

test('adding and removing edit the parent row, honouring defaults and limits', () => {
    const row = { parts: [] };
    const nested = factory({ row, key: 'parts', minItems: 1, maxItems: 2, rowDefaults: { sku: null } });
    nested.init();

    nested.add();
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
