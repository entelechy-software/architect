import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    return source.slice(start, source.indexOf('\n/**', start));
};
const nodeKey = new Function(`${slice('architectNodeKey')}; return architectNodeKey;`)();
const editor = new Function('architectNodeKey', `${slice('architectNodeGraphEditor')}; return architectNodeGraphEditor;`)(nodeKey);

test('arrows move a node, Shift moves further', () => {
    assert.deepEqual(nodeKey('ArrowLeft', false), { type: 'move', dx: -10, dy: 0 });
    assert.deepEqual(nodeKey('ArrowDown', false), { type: 'move', dx: 0, dy: 10 });
    assert.deepEqual(nodeKey('ArrowRight', true), { type: 'move', dx: 40, dy: 0 });
    assert.deepEqual(nodeKey('ArrowUp', true), { type: 'move', dx: 0, dy: -40 });
});

test('Enter and Space connect, Escape cancels, Delete and Backspace remove, others are ignored', () => {
    assert.equal(nodeKey('Enter', false).type, 'connect');
    assert.equal(nodeKey(' ', false).type, 'connect');
    assert.equal(nodeKey('Escape', false).type, 'cancel');
    assert.equal(nodeKey('Delete', false).type, 'remove');
    assert.equal(nodeKey('Backspace', false).type, 'remove');
    assert.equal(nodeKey('Tab', false), null);
    assert.equal(nodeKey('a', false), null);
});

function graph() {
    const component = editor({ wireField: 'formData.graph', availableNodeTypes: ['start', 'end'] });
    const synced = [];
    component.$wire = { set: (field, value) => synced.push(JSON.parse(JSON.stringify(value))) };
    component.$refs = { status: { textContent: '' }, canvas: { querySelector: () => null } };
    component.nodes = [{ id: 'a', type: 'start', x: 5, y: 20 }, { id: 'b', type: 'end', x: 50, y: 60 }];
    component.edges = [];
    component.renderNodes = () => {};
    component.renderEdges = () => {};
    const press = (node, key, extra = {}) => component.onNodeKey(node, { key, shiftKey: false, preventDefault() {}, ...extra });

    return { component, synced, press };
}

test('keyboard moves are clamped at the canvas edge and synced', () => {
    const { component, synced, press } = graph();
    press(component.nodes[0], 'ArrowLeft');
    assert.equal(component.nodes[0].x, 0);
    press(component.nodes[0], 'ArrowDown');
    assert.equal(component.nodes[0].y, 30);
    assert.equal(synced.at(-1).nodes[0].y, 30);
});

test('Enter on one node then another connects them; Escape cancels a pending connection', () => {
    const { component, synced, press } = graph();
    press(component.nodes[0], 'Enter');
    assert.equal(component.pendingConnection, 'a');
    press(component.nodes[1], 'Enter');
    assert.deepEqual(component.edges, [{ from: 'a', to: 'b' }]);
    assert.equal(component.pendingConnection, null);
    assert.deepEqual(synced.at(-1).edges, [{ from: 'a', to: 'b' }]);

    press(component.nodes[0], 'Enter');
    press(component.nodes[0], 'Escape');
    assert.equal(component.pendingConnection, null);
});

test('deleting a node also removes the edges that touch it', () => {
    const { component, synced, press } = graph();
    component.edges = [{ from: 'a', to: 'b' }, { from: 'b', to: 'a' }];
    press(component.nodes[0], 'Delete');
    assert.deepEqual(component.nodes.map((n) => n.id), ['b']);
    assert.deepEqual(component.edges, []);
    assert.deepEqual(synced.at(-1), { nodes: [{ id: 'b', type: 'end', x: 50, y: 60 }], edges: [] });
});

test('connections can be removed one by one, and a duplicate connection is not added twice', () => {
    const { component, synced, press } = graph();
    press(component.nodes[0], 'Enter');
    press(component.nodes[1], 'Enter');
    press(component.nodes[0], 'Enter');
    press(component.nodes[1], 'Enter');
    assert.equal(component.edges.length, 1);

    component.edges.push({ from: 'b', to: 'a' });
    component.removeEdge(0);
    assert.deepEqual(component.edges, [{ from: 'b', to: 'a' }]);
    assert.deepEqual(synced.at(-1).edges, [{ from: 'b', to: 'a' }]);
    assert.equal(component.$refs.status.textContent, 'Connection from a to b removed');

    component.removeEdge(5);
    assert.equal(component.edges.length, 1);
});
