import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectDialog } from '../../resources/js/components/architectDialog.js';

function setup() {
    const body = {};
    const opener = { isConnected: true, focused: 0, focus() { this.focused++; globalThis.document.activeElement = this; } };
    const panel = { focused: 0, focus() { this.focused++; globalThis.document.activeElement = this; }, contains(el) { return el === this; }, querySelectorAll() { return []; } };
    globalThis.document = { activeElement: opener, body };
    let watch;
    const ticks = [];
    const dialog = architectDialog(true);
    dialog.$refs = { dialog: panel };
    dialog.$watch = (key, fn) => { watch = fn; };
    dialog.$nextTick = fn => ticks.push(fn);
    dialog.init();
    return { dialog, opener, panel, ticks, watch, close() { dialog.open = false; watch(false); } };
}

test('focus management is opt-in', () => {
    const dialog = architectDialog();
    dialog.open = false;
    dialog.show();
    assert.equal(dialog.open, true);
});

test('opening focuses the panel and closing restores the opener', () => {
    const { dialog, opener, panel, ticks, close } = setup();
    dialog.show();
    ticks.shift()();
    assert.equal(panel.focused, 1);
    close();
    assert.equal(opener.focused, 1);
});

test('a queued focus cannot run after a rapid close', () => {
    const { dialog, opener, panel, ticks, close } = setup();
    dialog.show();
    close();
    ticks.shift()();
    assert.equal(panel.focused, 0);
    assert.equal(globalThis.document.activeElement, opener);
});

test('closing does not steal focus moved elsewhere or to a removed opener', () => {
    const { dialog, opener, ticks, close } = setup();
    dialog.show();
    ticks.shift()();
    globalThis.document.activeElement = {};
    close();
    assert.equal(opener.focused, 0);

    dialog.show();
    opener.isConnected = false;
    dialog.previousFocus = opener;
    ticks.shift()();
    close();
    assert.equal(opener.focused, 0);
});

test('repeated open events do not replace the original opener', () => {
    const { dialog, opener, panel, ticks, close } = setup();
    dialog.show();
    ticks.shift()();
    dialog.show();
    assert.equal(panel.focused, 1);
    close();
    assert.equal(opener.focused, 1);
});

test('a rapid reopen retains the opener and ignores stale close notifications', () => {
    const { dialog, opener, panel, ticks, watch, close } = setup();
    dialog.show();
    ticks.shift()();
    dialog.open = false;
    dialog.show();
    watch(false);
    ticks.shift()();
    assert.equal(globalThis.document.activeElement, panel);
    close();
    assert.equal(globalThis.document.activeElement, opener);
});

test('destroying an open dialog cancels queued focus and restores its opener', () => {
    const { dialog, opener, panel, ticks } = setup();
    dialog.show();
    globalThis.document.activeElement = panel;
    dialog.destroy();
    ticks.shift()();
    assert.equal(panel.focused, 0);
    assert.equal(opener.focused, 1);
});

test('destroying after Alpine releases dialog refs still restores the opener', () => {
    const { dialog, opener, panel } = setup();
    dialog.show();
    panel.isConnected = false;
    globalThis.document.activeElement = panel;
    delete dialog.$refs.dialog;
    dialog.destroy();
    assert.equal(opener.focused, 1);
});

test('explicit close and the open watcher notify nested dialogs only once', () => {
    const events = [];
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
    const { dialog, panel, ticks, watch } = setup();
    const descendants = ['outer', 'inner'].map(name => ({
        dispatchEvent(event) { events.push(`${name}:${event.type}`); },
    }));
    panel.querySelectorAll = () => descendants;

    dialog.show();
    ticks.shift()();
    dialog.close();
    watch(false);

    assert.deepEqual(events, [
        'inner:architect:dialog:ancestor-close',
        'outer:architect:dialog:ancestor-close',
    ]);
});

test('native modal opening and closing is cancelled safely when state changes quickly', () => {
    const body = {};
    const opener = { isConnected: true, focus() { globalThis.document.activeElement = this; } };
    const panel = {
        open: false,
        contains(el) { return el === this; },
        querySelectorAll() { return []; },
        showModal() { this.open = true; globalThis.document.activeElement = this; },
        close() { this.open = false; globalThis.document.activeElement = opener; },
    };
    globalThis.document = { activeElement: opener, body };
    const ticks = [];
    let watch;
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.$watch = (_, fn) => { watch = fn; };
    dialog.$nextTick = fn => ticks.push(fn);
    dialog.init();
    dialog.show();
    dialog.open = false;
    watch(false);
    ticks.shift()();
    assert.equal(panel.open, false);
    dialog.show();
    ticks.shift()();
    assert.equal(panel.open, true);
    dialog.open = false;
    watch(false);
    assert.equal(panel.open, false);
    assert.equal(globalThis.document.activeElement, opener);
});

test('native backdrop dismissal only responds to clicks outside the panel rectangle', () => {
    const panel = { getBoundingClientRect: () => ({ left: 10, right: 100, top: 20, bottom: 80 }) };
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.open = true;
    dialog.backdrop({ target: panel, clientX: 30, clientY: 40 });
    assert.equal(dialog.open, true);
    dialog.backdrop({ target: {}, clientX: 0, clientY: 0 });
    assert.equal(dialog.open, true);
    dialog.backdrop({ target: panel, clientX: 5, clientY: 40 });
    assert.equal(dialog.open, false);
});

test('direct open state mutation also activates a native modal', () => {
    const opener = { isConnected: true };
    globalThis.document = { activeElement: opener, body: {} };
    const panel = { open: false, showModal() { this.open = true; }, querySelectorAll() { return []; } };
    const ticks = [];
    let watch;
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.$watch = (_, fn) => { watch = fn; };
    dialog.$nextTick = fn => ticks.push(fn);
    dialog.init();
    dialog.open = true;
    watch(true);
    ticks.shift()();
    assert.equal(panel.open, true);
    assert.equal(dialog.previousFocus, opener);
});

test('native modal opening focuses an inner control when the browser does not', () => {
    const opener = { isConnected: true };
    const closeButton = { focus() { globalThis.document.activeElement = this; } };
    const panel = {
        open: false,
        showModal() { this.open = true; },
        querySelector() { return closeButton; },
        querySelectorAll() { return []; },
    };
    globalThis.document = { activeElement: opener, body: {} };
    const ticks = [];
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.$nextTick = fn => ticks.push(fn);
    dialog.open = true;
    dialog.active = true;
    dialog.activate();
    ticks.shift()();
    assert.equal(globalThis.document.activeElement, closeButton);
});

test('native modal restores a dispatched opener when clicking did not focus it', () => {
    const opener = { isConnected: true, focus() { globalThis.document.activeElement = this; } };
    const priorFocus = {};
    const closeButton = { focus() { globalThis.document.activeElement = this; } };
    const panel = {
        open: false,
        contains(el) { return el === this || el === closeButton; },
        showModal() { this.open = true; },
        close() { this.open = false; globalThis.document.activeElement = priorFocus; },
        querySelector() { return closeButton; },
        querySelectorAll() { return []; },
    };
    globalThis.document = { activeElement: priorFocus, body: {} };
    const ticks = [];
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.$nextTick = fn => ticks.push(fn);
    dialog.show({ target: opener });
    ticks.shift()();
    dialog.close();
    assert.equal(globalThis.document.activeElement, opener);
});

test('native modal keeps valid browser autofocus instead of selecting an earlier button', () => {
    const opener = { isConnected: true };
    const earlierButton = { focus() { globalThis.document.activeElement = this; } };
    const autofocus = { focus() { globalThis.document.activeElement = this; } };
    const panel = {
        open: false,
        contains(el) { return el === this || el === earlierButton || el === autofocus; },
        showModal() { this.open = true; globalThis.document.activeElement = autofocus; },
        querySelector(selector) { return selector === '[autofocus]' ? autofocus : earlierButton; },
        querySelectorAll() { return []; },
    };
    globalThis.document = { activeElement: opener, body: {} };
    const ticks = [];
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.$nextTick = fn => ticks.push(fn);
    dialog.open = true;
    dialog.active = true;
    dialog.activate();
    ticks.shift()();
    assert.equal(globalThis.document.activeElement, autofocus);
});

test('closing a parent notifies nested dialogs from inside out before closing the parent', () => {
    const events = [];
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
    globalThis.document = { activeElement: {}, body: {} };
    const descendants = ['outer', 'inner'].map(name => ({
        dispatchEvent(event) { events.push(`${name}:${event.type}`); },
    }));
    const panel = {
        open: true,
        querySelectorAll() { return descendants; },
        close() { this.open = false; events.push('parent:close'); },
        contains() { return false; },
    };
    const dialog = architectDialog(false, true);
    dialog.$refs = { dialog: panel };
    dialog.open = true;
    dialog.active = true;
    dialog.close();
    assert.deepEqual(events, ['inner:architect:dialog:ancestor-close', 'outer:architect:dialog:ancestor-close', 'parent:close']);
});
