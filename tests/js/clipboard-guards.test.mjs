import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('export function installClipboardGuards(');
const body = source.slice(start, source.indexOf('\n/**', start)).replace('export function', 'function');
const install = new Function(`${body}; return installClipboardGuards;`)();

class FakeCustomEvent {
    constructor(type, init) { this.type = type; this.detail = init?.detail; }
}
globalThis.CustomEvent = FakeCustomEvent;

function setup() {
    const listeners = {};
    const doc = {
        activeElement: null,
        addEventListener: (type, fn, capture) => { listeners[type] = { fn, capture }; },
    };
    install(doc);

    const holder = (attrs) => {
        const dispatched = [];
        const el = { nodeType: 1, closest: (selector) => (attrs.some((a) => selector === `[${a}]`) ? el : null), dispatchEvent: (e) => dispatched.push(e), dispatched };

        return el;
    };
    const fire = (type, target, extra = {}) => {
        const event = { type, target, defaultPrevented: false, stopped: false, preventDefault() { this.defaultPrevented = true; }, stopPropagation() { this.stopped = true; }, ...extra };
        listeners[type].fn(event);

        return event;
    };

    return { doc, listeners, holder, fire };
}

test('guards are installed once per document and use the capture phase', () => {
    const { doc, listeners } = setup();
    assert.deepEqual(Object.keys(listeners).sort(), ['beforeinput', 'copy', 'cut', 'drop', 'paste']);
    assert.ok(Object.values(listeners).every((l) => l.capture === true));

    let added = 0;
    doc.addEventListener = () => { added += 1; };
    install(doc);
    assert.equal(added, 0);
});

test('copy and cut are cancelled inside a copy-blocked field, and the host is told', () => {
    const { holder, fire } = setup();
    const field = holder(['data-block-copy']);

    for (const type of ['copy', 'cut']) {
        const event = fire(type, field);
        assert.equal(event.defaultPrevented, true, type);
        assert.equal(event.stopped, true, type);
    }
    assert.deepEqual(field.dispatched.map((e) => [e.type, e.detail.action]), [['architect-clipboard-blocked', 'copy'], ['architect-clipboard-blocked', 'cut']]);
});

test('paste, text drops and clipboard-driven input are cancelled inside a paste-blocked field', () => {
    const { holder, fire } = setup();
    const field = holder(['data-block-paste']);

    assert.equal(fire('paste', field).defaultPrevented, true);
    assert.equal(fire('drop', field, { dataTransfer: { types: ['text/plain'] } }).defaultPrevented, true);
    assert.equal(fire('beforeinput', field, { inputType: 'insertFromPaste' }).defaultPrevented, true);
});

test('typing, file drops and ordinary beforeinput are never blocked', () => {
    const { holder, fire } = setup();
    const field = holder(['data-block-paste']);

    assert.equal(fire('beforeinput', field, { inputType: 'insertText' }).defaultPrevented, false);
    assert.equal(fire('drop', field, { dataTransfer: { types: ['Files'] } }).defaultPrevented, false);
});

test('the two protections are independent and unmarked fields are untouched', () => {
    const { holder, fire } = setup();
    const copyOnly = holder(['data-block-copy']);
    const pasteOnly = holder(['data-block-paste']);
    const plain = holder([]);

    assert.equal(fire('paste', copyOnly).defaultPrevented, false);
    assert.equal(fire('copy', pasteOnly).defaultPrevented, false);
    assert.equal(fire('copy', plain).defaultPrevented, false);
    assert.equal(fire('paste', plain).defaultPrevented, false);
});

test('a text-node target and a focused-element fallback still find the field', () => {
    const { doc, holder, fire } = setup();
    const field = holder(['data-block-copy']);

    assert.equal(fire('copy', { nodeType: 3, parentElement: field }).defaultPrevented, true);

    doc.activeElement = field;
    assert.equal(fire('copy', null).defaultPrevented, true);
});
