import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    return source.slice(start, source.indexOf('\n/**', start));
};
const checksFn = new Function(`${slice('architectPasswordChecks')}; return architectPasswordChecks;`)();
const factory = new Function('architectPasswordChecks', `${slice('architectPasswordStrength')}; return architectPasswordStrength;`)(checksFn);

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

const requirements = [
    { key: 'length', label: 'Length' },
    { key: 'mixedCase', label: 'Case' },
    { key: 'numbers', label: 'Number' },
    { key: 'symbols', label: 'Symbol' },
];

test('each requirement is reported as met only when the value satisfies it', () => {
    const state = (value) => Object.fromEntries(checksFn(value, 8, requirements).map((c) => [c.key, c.met]));

    assert.deepEqual(state(''), { length: false, mixedCase: false, numbers: false, symbols: false });
    assert.deepEqual(state('abcdefgh'), { length: true, mixedCase: false, numbers: false, symbols: false });
    assert.deepEqual(state('Abcdefg1!'), { length: true, mixedCase: true, numbers: true, symbols: true });
    assert.deepEqual(state('ABCDEFGH'), { length: true, mixedCase: false, numbers: false, symbols: false });
});

test('the checklist follows typing and keeps the provided labels', () => {
    const { c } = component({ minLength: 8, requirements });
    assert.deepEqual(c.checks.map((x) => x.label), ['Length', 'Case', 'Number', 'Symbol']);
    assert.ok(c.checks.every((x) => x.met === false));

    c.evaluate('Abcdefg1!');
    assert.ok(c.checks.every((x) => x.met));
});

test('no configured requirements means an empty checklist', () => {
    const { c } = component({ minLength: 8 });
    c.evaluate('whatever');
    assert.deepEqual(c.checks, []);
});

test('with the strength display switched off, typing still works without a meter element', () => {
    const { c, synced } = component();
    c.$refs.meter = undefined;

    assert.doesNotThrow(() => c.onInput('anything'));
    assert.deepEqual(synced.at(-1), ['formData.password', 'anything']);
});

test('strength messages use the supplied localized labels and preserve default labels', () => {
    const localized = component({ minLength: 8, strengthLabels: ['Lowest', 'Low', 'Middle', 'High', 'Highest'] });
    localized.c.evaluate('a');
    assert.equal(localized.c.label, 'Lowest');
    localized.c.evaluate('Abcdefg1!');
    assert.equal(localized.c.label, 'Highest');
    assert.equal(localized.c.$refs.meter.dataset.label, 'Highest');
    localized.c.evaluate('');
    assert.equal(localized.c.label, '');

    const defaultLabels = component();
    defaultLabels.c.evaluate('a');
    assert.equal(defaultLabels.c.label, 'Very weak');
});
