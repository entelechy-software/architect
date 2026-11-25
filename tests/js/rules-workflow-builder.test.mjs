import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectRulesWorkflowBuilder(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectRulesWorkflowBuilder;`)();

function element(tag) {
    return {
        tag, dataset: {}, children: [], listeners: {}, className: '', textContent: '', value: '',
        set innerHTML(_) { this.children = []; },
        appendChild(child) { this.children.push(child); },
        addEventListener(name, handler) { this.listeners[name] = handler; },
    };
}

test('add edge is unavailable until two nodes exist and then adds each unused pair once', () => {
    const previous = globalThis.document;
    globalThis.document = { createElement: element };
    try {
        const component = factory({ wireField: 'formData.flow', availableNodeTypes: ['trigger'] });
        component.$refs = { nodes: element('div'), edges: element('div') };
        component.$wire = { get: () => null, set() {} };
        component.init();

        assert.equal(component.canAddEdge, false);
        assert.match(component.edgeHint, /at least two nodes/);
        component.addEdge();
        assert.deepEqual(component.edges, []);

        component.addNode();
        assert.equal(component.canAddEdge, false);
        component.addNode();
        assert.equal(component.canAddEdge, true);

        component.addEdge();
        component.addEdge();
        assert.deepEqual(component.edges, [{ from: 'node-0', to: 'node-1' }, { from: 'node-1', to: 'node-0' }]);
        assert.equal(component.canAddEdge, false);
        assert.match(component.edgeHint, /already connected/);
        component.addEdge();
        assert.equal(component.edges.length, 2);
    } finally {
        if (previous === undefined) delete globalThis.document;
        else globalThis.document = previous;
    }
});

test('node badges are sized and node/edge removal use outlined danger buttons', () => {
    const previous = globalThis.document;
    globalThis.document = { createElement: element };
    try {
        const writes = [];
        const component = factory({ wireField: 'formData.flow', availableNodeTypes: ['trigger', 'action'] });
        component.$refs = { nodes: element('div'), edges: element('div') };
        component.$wire = { get: () => null, set: (_, value) => writes.push(structuredClone(value)) };
        component.init();
        component.addNode();
        component.addNode();
        component.addEdge();

        const [nodeRow] = component.$refs.nodes.children;
        const badge = nodeRow.children[0];
        assert.equal(badge.dataset.size, 'md');
        assert.equal(badge.textContent, 'node-0');

        const buttons = [
            ...component.$refs.nodes.children.map((row) => row.children.at(-1)),
            ...component.$refs.edges.children.map((row) => row.children.at(-1)),
        ];
        assert.equal(buttons.length, 3);
        for (const button of buttons) {
            assert.equal(button.className, 'arch-button');
            assert.deepEqual(button.dataset, { variant: 'outline', color: 'danger', size: 'sm' });
            assert.equal(button.textContent, 'Remove');
        }

        component.$refs.nodes.children[0].children.at(-1).listeners.click();
        assert.deepEqual(component.edges, []);
        assert.deepEqual(writes.at(-1).nodes.map((node) => node.id), ['node-1']);
    } finally {
        if (previous === undefined) delete globalThis.document;
        else globalThis.document = previous;
    }
});
