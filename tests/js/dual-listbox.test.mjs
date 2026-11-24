import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectDualListbox(');
const end = source.indexOf('\n/**', start);
const factory = new Function(`${source.slice(start, end)}; return architectDualListbox;`)();

function element() {
    return {
        dataset: {},
        children: [],
        listeners: {},
        set innerHTML(value) { this.children = []; },
        appendChild(child) { this.children.push(child); },
        addEventListener(name, handler) { this.listeners[name] = handler; },
        querySelectorAll() { return this.children.flatMap(child => child.children); },
    };
}

test('double-click transfers only the clicked option in either direction and preserves click targets', () => {
    const previous = globalThis.document;
    globalThis.document = { createElement: element };
    try {
        const writes = [];
        const component = factory({ wireField: 'formData.roles', options: { editor: 'Editor', admin: 'Admin', viewer: 'Viewer' } });
        component.$refs = { available: element(), selected: element() };
        component.$wire = { get: () => ['viewer'], set: (key, value) => writes.push([key, [...value]]) };
        component.init();

        const [editor, admin] = component.$refs.available.children[0].children;
        admin.listeners.click();
        editor.listeners.click();
        assert.equal(component.$refs.available.children[0].children[0], editor);
        assert.equal(editor.dataset.highlighted, 'true');
        editor.listeners.click();
        assert.equal(editor.dataset.highlighted, 'false');
        editor.listeners.dblclick();
        assert.deepEqual(component.selectedKeys, ['viewer', 'editor']);
        assert.deepEqual(component.highlighted, ['admin']);

        const selectedEditor = component.$refs.selected.children[0].children[1];
        selectedEditor.listeners.click();
        selectedEditor.listeners.click();
        selectedEditor.listeners.dblclick();
        assert.deepEqual(component.selectedKeys, ['viewer']);
        assert.deepEqual(component.highlighted, ['admin']);
        assert.deepEqual(writes, [
            ['formData.roles', ['viewer', 'editor']],
            ['formData.roles', ['viewer']],
        ]);

        component.moveToSelected();
        assert.deepEqual(component.selectedKeys, ['viewer', 'admin']);
        component.toggleHighlight('viewer');
        component.moveToAvailable();
        assert.deepEqual(component.selectedKeys, ['admin']);
        assert.deepEqual(component.highlighted, []);
    } finally {
        if (previous === undefined) delete globalThis.document;
        else globalThis.document = previous;
    }
});
