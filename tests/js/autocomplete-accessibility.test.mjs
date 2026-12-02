import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectAutocomplete(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectAutocomplete;`)();

function setup() {
    const calls = [];
    const container = {
        id: 'field-lookup-suggestions',
        children: [],
        set innerHTML(value) { assert.equal(value, ''); this.children = []; },
        appendChild(child) { this.children.push(child); },
    };
    const component = factory({ wireField: 'formData.lookup', options: { a: 'Alpha', b: 'Beta', c: 'Albatross' } });
    component.$refs = { input: { value: '' }, suggestions: container };
    component.$wire = { get: () => '', set: (...args) => calls.push(args) };
    return { component, container, calls };
}

test('autocomplete marks the active option and wraps in both directions', () => {
    const original = globalThis.document;
    globalThis.document = {
        createElement: () => ({
            dataset: {}, attributes: {}, handlers: {},
            setAttribute(name, value) { this.attributes[name] = value; },
            addEventListener(name, callback) { this.handlers[name] = callback; },
        }),
    };
    try {
        const { component, container, calls } = setup();
        component.filter('al');
        assert.deepEqual(container.children.map(item => item.textContent), ['Alpha', 'Albatross']);
        assert.equal(container.children[0].attributes.role, 'option');
        assert.equal(container.children[0].id, 'field-lookup-suggestions-option-0');
        component.move(-1);
        assert.equal(component.activeIndex, 1);
        assert.equal(container.children[1].attributes['aria-selected'], 'true');
        component.move(1);
        assert.equal(component.activeIndex, 0);
        let prevented = false;
        component.onEnter({ preventDefault() { prevented = true; } });
        assert.equal(prevented, true);
        assert.deepEqual(calls, [['formData.lookup', 'Alpha']]);
        assert.equal(component.$refs.input.value, 'Alpha');
        assert.equal(container.children.length, 0);
        assert.equal(component.activeIndex, -1);

        component.filter('beta');
        container.children[0].handlers.click();
        assert.equal(component.$refs.input.value, 'Beta');
        assert.deepEqual(calls.at(-1), ['formData.lookup', 'Beta']);
        component.filter('alpha');
        let pointerPrevented = false;
        container.children[0].handlers.pointerdown({ preventDefault() { pointerPrevented = true; } });
        assert.equal(pointerPrevented, true);
        assert.equal(component.$refs.input.value, 'Alpha');
    } finally {
        globalThis.document = original;
    }
});

test('enter or blur flushes pending free text before the form submits', () => {
    const original = globalThis.document;
    globalThis.document = {
        createElement: () => ({
            dataset: {}, setAttribute() {}, addEventListener() {},
        }),
    };
    try {
        const { component, calls } = setup();
        component.$refs.input.value = 'custom';
        component.onInput('custom');
        let prevented = false;
        component.onEnter({ preventDefault() { prevented = true; } });
        assert.equal(prevented, false);
        assert.deepEqual(calls, [['formData.lookup', 'custom', false]]);
        assert.equal(component._debounce, null);

        component.$refs.input.value = 'other';
        component.onInput('other');
        component.onBlur();
        assert.deepEqual(calls.at(-1), ['formData.lookup', 'other', false]);
        assert.equal(component._debounce, null);
        assert.equal(component.suggestions.length, 0);
    } finally {
        globalThis.document = original;
    }
});
