import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectPasswordStrength(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectPasswordStrength;`)();

function component(options = {}) {
    const synced = [];
    const c = factory({ wireField: 'formData.password', ...options });
    c.$wire = { get: () => null, set: (field, value) => synced.push([field, value]) };
    c.$refs = { input: { value: '' }, confirm: { value: '' }, meter: { style: { setProperty() {} }, dataset: {} } };

    return { c, synced };
}

test('the password starts hidden and the reveal toggle flips it back and forth', () => {
    const { c } = component();
    assert.equal(c.revealed, false);
    c.toggleReveal();
    assert.equal(c.revealed, true);
    c.toggleReveal();
    assert.equal(c.revealed, false);
});

test('typing in the confirmation writes the companion field, and nothing without one', () => {
    const { c, synced } = component({ confirmationField: 'formData.password_confirmation' });
    c.onConfirmInput('abc');
    assert.deepEqual(synced, [['formData.password_confirmation', 'abc']]);

    const none = component();
    none.c.onConfirmInput('abc');
    assert.deepEqual(none.synced, []);
});
