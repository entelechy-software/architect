import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectRepeater(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectRepeater;`)();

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
