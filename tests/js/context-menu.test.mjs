import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    architectContextMenu,
    architectContextMenuItems,
    architectContextMenuKey,
    architectContextMenuNext,
    architectContextMenuPosition,
    architectContextMenuSafeHref,
} from '../../resources/js/components/architectContextMenu.js';

test('only relative, http(s), mailto and tel URLs are safe', () => {
    for (const ok of ['/a', 'a/b', '#x', '?q=1', './x', '../x', 'https://e.com/a', 'HTTP://e.com', 'mailto:a@b.c', 'tel:+1']) {
        assert.equal(architectContextMenuSafeHref(ok), ok.trim(), ok);
    }

    for (const bad of ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:x', 'data:text/html,x', 'vbscript:x', '//evil.example', '', 'java\tscript:x', null, undefined, 5]) {
        assert.equal(architectContextMenuSafeHref(bad), null, String(bad));
    }
});

test('keys come from labels', () => {
    assert.equal(architectContextMenuKey('Move to…'), 'move-to');
    assert.equal(architectContextMenuKey('  Delete  '), 'delete');
});

test('a target can hide and disable items by key', () => {
    const items = [
        { label: 'Open', href: '/x' },
        { label: 'Rename', event: 'r' },
        { label: 'Delete', event: 'd' },
    ];

    const result = architectContextMenuItems(items, { hide: ['rename'], disable: ['delete'] });

    assert.deepEqual(result.map((i) => [i.key, i.disabled]), [['open', false], ['delete', true]]);
});

test('items with an unsafe href or no action are disabled', () => {
    const result = architectContextMenuItems([{ label: 'Bad', href: 'javascript:alert(1)' }, { label: 'Inert' }, { label: 'Fn', action() {} }]);

    assert.deepEqual(result.map((i) => i.disabled), [true, true, false]);
});

test('dividers never lead, trail or double up, even after items are hidden', () => {
    const items = [{ separator: true }, { label: 'A', event: 'a' }, { separator: true }, { label: 'B', event: 'b' }, { separator: true }, { separator: true }, { label: 'C', event: 'c' }, { separator: true }];

    assert.deepEqual(architectContextMenuItems(items).map((i) => i.separator ? '|' : i.key), ['a', '|', 'b', '|', 'c']);
    assert.deepEqual(architectContextMenuItems(items, { hide: ['b'] }).map((i) => i.separator ? '|' : i.key), ['a', '|', 'c']);
    assert.deepEqual(architectContextMenuItems(items, { hide: ['a', 'c'] }).map((i) => i.separator ? '|' : i.key), ['b']);
});

test('the menu opens at the pointer when it fits', () => {
    assert.deepEqual(architectContextMenuPosition(100, 120, 200, 150, 1000, 800), { left: 100, top: 120 });
});

test('it opens to the left and above when it would run off the right or bottom', () => {
    assert.deepEqual(architectContextMenuPosition(900, 700, 200, 150, 1000, 800), { left: 700, top: 550 });
});

test('it never goes past the margin, even on a tiny screen', () => {
    assert.deepEqual(architectContextMenuPosition(5, 5, 200, 150, 1000, 800), { left: 8, top: 8 });
    assert.deepEqual(architectContextMenuPosition(100, 100, 400, 400, 300, 300), { left: 8, top: 8 });
});

const items = [
    { label: 'Open' },
    { separator: true },
    { label: 'Rename' },
    { label: 'Duplicate', disabled: true },
    { label: 'Delete' },
];

test('arrows wrap and skip dividers and disabled items', () => {
    assert.equal(architectContextMenuNext(items, -1, 'ArrowDown'), 0);
    assert.equal(architectContextMenuNext(items, 0, 'ArrowDown'), 2);
    assert.equal(architectContextMenuNext(items, 2, 'ArrowDown'), 4, 'skips the disabled one');
    assert.equal(architectContextMenuNext(items, 4, 'ArrowDown'), 0, 'wraps');
    assert.equal(architectContextMenuNext(items, 0, 'ArrowUp'), 4);
    assert.equal(architectContextMenuNext(items, -1, 'ArrowUp'), 4);
});

test('Home and End go to the first and last enabled item', () => {
    assert.equal(architectContextMenuNext(items, 2, 'Home'), 0);
    assert.equal(architectContextMenuNext(items, 2, 'End'), 4);
});

test('typing a letter jumps to the next enabled item starting with it', () => {
    assert.equal(architectContextMenuNext(items, 0, 'r'), 2);
    assert.equal(architectContextMenuNext(items, 0, 'D'), 4, 'the disabled Duplicate is skipped');
    assert.equal(architectContextMenuNext(items, 0, 'z'), null);
    assert.equal(architectContextMenuNext(items, 0, 'Enter'), null);
    assert.equal(architectContextMenuNext(items, 0, ' '), null);
});

test('a menu with nothing enabled has nowhere to go', () => {
    assert.equal(architectContextMenuNext([{ label: 'A', disabled: true }], -1, 'ArrowDown'), null);
    assert.equal(architectContextMenuNext([], -1, 'ArrowDown'), null);
});

// ── the component, with just enough of a DOM ─────────────────────────────

function fakeTarget({ context, hide, disable } = {}) {
    return { dataset: { context, contextHide: hide, contextDisable: disable }, isConnected: true, focus() { this.focused = true; }, closest() { return null; } };
}

function mount(options = {}) {
    const calls = [];
    globalThis.window = {
        listeners: {},
        dispatchEvent: (e) => { calls.push([e.type, e.detail]); return true; },
        addEventListener() {}, removeEventListener() {},
        open: (...a) => calls.push(['open', a]),
        location: { assign: (h) => calls.push(['assign', h]) },
        innerWidth: 1000, innerHeight: 800,
    };
    globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };
    globalThis.HTMLElement = class {};
    globalThis.Element = class {};
    const c = architectContextMenu(options);
    c.$el = { contains: () => true, addEventListener() {}, removeEventListener() {} };
    c.root = c.$el;

    return { c, calls };
}

test('choosing an item dispatches the select event and then the item event, with the target context', () => {
    const { c, calls } = mount({ name: 'files', items: [{ label: 'Rename', event: 'file:rename' }] });
    c.target = fakeTarget();
    c.context = { id: 4 };
    c.prepared = architectContextMenuItems([{ label: 'Rename', event: 'file:rename' }]);

    c.choose(0);

    assert.deepEqual(calls.map(([type]) => type), ['architect:context-menu:select', 'file:rename']);
    assert.deepEqual(calls[1][1].context, { id: 4 });
    assert.equal(calls[1][1].key, 'rename');
    assert.equal(calls[1][1].name, 'files');
});

test('a function item receives the context and the target', () => {
    const { c } = mount();
    const seen = [];
    c.target = fakeTarget();
    c.context = { id: 9 };
    c.prepared = architectContextMenuItems([{ label: 'Go', action: (ctx, target) => seen.push([ctx, target]) }]);

    c.choose(0);

    assert.deepEqual(seen[0][0], { id: 9 });
    assert.equal(seen[0][1], c.target);
});

test('a wire item calls the Livewire method with the context', () => {
    const { c } = mount();
    const called = [];
    c.$wire = { archive: (ctx) => called.push(ctx) };
    c.target = fakeTarget();
    c.context = { id: 3 };
    c.prepared = architectContextMenuItems([{ label: 'Archive', wire: 'archive' }]);

    c.choose(0);

    assert.deepEqual(called, [{ id: 3 }]);
});

test('a wire item whose method is missing warns instead of throwing', () => {
    const { c } = mount();
    const warned = [];
    const original = console.warn;
    console.warn = (m) => warned.push(m);
    c.$wire = {};
    c.target = fakeTarget();
    c.prepared = architectContextMenuItems([{ label: 'Nope', wire: 'nope' }]);

    try { c.choose(0); } finally { console.warn = original; }

    assert.equal(warned.length, 1);
});

test('a link item navigates, in a new tab when asked or with ctrl/cmd, and never to an unsafe URL', () => {
    const { c, calls } = mount();
    c.target = fakeTarget();
    c.prepared = architectContextMenuItems([{ label: 'Open', href: '/f/1' }, { label: 'Tab', href: '/f/2', newTab: true }, { label: 'Bad', href: 'javascript:alert(1)' }]);

    c.choose(0);
    c.choose(0, { ctrlKey: true });
    c.choose(1);
    c.choose(2);

    assert.deepEqual(calls.filter(([t]) => t === 'assign' || t === 'open'), [['assign', '/f/1'], ['open', ['/f/1', '_blank', 'noopener']], ['open', ['/f/2', '_blank', 'noopener']]]);
});

test('a disabled item does nothing', () => {
    const { c, calls } = mount();
    c.target = fakeTarget();
    c.prepared = architectContextMenuItems([{ label: 'Rename', event: 'r', disabled: true }]);

    c.choose(0);

    assert.deepEqual(calls, []);
});

test('items are read from the target: its hide and disable lists apply', () => {
    const { c } = mount({ items: [{ label: 'Open', href: '/x' }, { label: 'Rename', event: 'r' }, { label: 'Delete', event: 'd' }] });

    const prepared = c.itemsFor(fakeTarget({ hide: 'open', disable: 'delete' }));

    assert.deepEqual(prepared.map((i) => [i.key, i.disabled]), [['rename', false], ['delete', true]]);
});

test('mirrored items are the visible, enabled controls of the target', () => {
    const control = (text, { disabled = false, hidden = false, danger = false, icon = '', aria = true } = {}) => ({
        disabled,
        className: danger ? 'arch-btn arch-btn-danger' : 'arch-btn',
        dataset: {},
        getAttribute: (n) => ({ 'aria-label': aria ? text : null, tooltip: aria ? null : text })[n] ?? null,
        getClientRects: () => (hidden ? [] : [1]),
        querySelector: () => (icon ? { className: icon } : null),
        textContent: aria ? text : '',
        click() { this.clicked = true; },
    });
    const controls = [control('Edit', { icon: 'fas fa-pen' }), control('Hidden', { hidden: true }), control('Off', { disabled: true }), control('Delete', { danger: true, aria: false })];
    const { c } = mount({ mirror: '.actions' });

    const prepared = c.mirrored({ querySelectorAll: () => controls });

    assert.deepEqual(prepared.map((i) => [i.label, i.icon, i.color]), [['Edit', 'fas fa-pen', undefined], ['Delete', '', 'danger']]);

    prepared[1].action();
    assert.equal(controls[3].clicked, true, 'choosing an item presses the button');
});
