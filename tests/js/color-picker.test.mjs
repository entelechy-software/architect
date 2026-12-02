import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectColorPicker(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectColorPicker;`)();

test('color swatch opens the native color picker without exposing a second field', () => {
    let opened = 0;
    const component = factory({ wireField: 'formData.color' });
    component.$refs = { native: { showPicker: () => opened++, click: () => assert.fail('Unexpected click fallback') } };
    component.openPicker();
    assert.equal(opened, 1);

    component.$refs.native = { click: () => opened++ };
    component.openPicker();
    assert.equal(opened, 2);
});

test('the text input displays the actual form value rather than an unsaved default', () => {
    for (const [value, expected] of [[null, ''], ['#123456', '#123456']]) {
        const writes = [];
        const component = factory({ wireField: 'formData.color' });
        component.$wire = { get: () => value, set: (...args) => writes.push(args) };
        component.$watch = () => {};
        component.init();
        assert.equal(component.value, expected);
        assert.deepEqual(writes, []);
    }
});
