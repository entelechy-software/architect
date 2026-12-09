import assert from 'node:assert/strict';
import test from 'node:test';
import { createArchitectGuidePath, registerArchitectGuidePath } from '../../resources/js/components/architectGuidePath.js';

test('registers the guide factory', () => {
    let registered;
    registerArchitectGuidePath({ data(name, factory) { registered = [name, factory]; } });
    assert.equal(registered[0], 'architectGuidePath');
    assert.equal(registered[1], createArchitectGuidePath);
});

test('navigates, handles a disappearing target and cleans up on finish', () => {
    const saved = {
        window: globalThis.window, document: globalThis.document,
        MutationObserver: globalThis.MutationObserver, requestAnimationFrame: globalThis.requestAnimationFrame,
        cancelAnimationFrame: globalThis.cancelAnimationFrame, getComputedStyle: globalThis.getComputedStyle,
    };
    const listeners = new Map();
    const nodes = new Map();
    const frames = new Map();
    let frameId = 0;
    let observer;
    let focus = '';
    const events = [];
    globalThis.window = {
        innerWidth: 800, innerHeight: 600,
        addEventListener(name, callback) { listeners.set(name, callback); },
        removeEventListener(name) { listeners.delete(name); },
    };
    globalThis.document = { body: {}, getElementById(id) { return nodes.get(id) ?? null; } };
    globalThis.MutationObserver = class {
        constructor(callback) { this.callback = callback; observer = this; }
        observe() {}
        disconnect() { this.disconnected = true; }
    };
    globalThis.requestAnimationFrame = (callback) => { frames.set(++frameId, callback); return frameId; };
    globalThis.cancelAnimationFrame = (id) => frames.delete(id);
    globalThis.getComputedStyle = () => ({ direction: 'ltr' });
    const flush = () => { const pending = [...frames.values()]; frames.clear(); pending.forEach(callback => callback()); };
    const node = {
        isConnected: true, closest: () => null, getClientRects: () => [{}],
        getBoundingClientRect: () => ({ left: 100, top: 100, right: 200, bottom: 150, width: 100, height: 50 }),
        scrollIntoView() {},
    };
    nodes.set('first', node);
    nodes.set('second', node);
    try {
        const guide = createArchitectGuidePath({ steps: [
            { target: 'first', title: 'First', description: 'First step' },
            { target: 'second', title: 'Second', description: 'Second step', placement: 'end' },
        ], overlay: true });
        guide.$refs = { panel: { offsetWidth: 200, offsetHeight: 100, focus() { focus = 'panel'; }, parentElement: { contains: () => false } }, trigger: { focus() { focus = 'trigger'; } }, next: { focus() { focus = 'next'; } } };
        guide.$el = { dataset: { guideName: 'review' } };
        guide.$nextTick = (callback) => callback();
        guide.$dispatch = (name, detail) => events.push([name, detail]);
        guide.start();
        flush();
        assert.equal(focus, 'panel');
        assert.equal(guide.targetAvailable, true);
        assert.equal(guide.panelStyle.top, '162px');
        guide.next();
        flush();
        assert.equal(guide.index, 1);
        assert.equal(guide.panelStyle.left, '212px');
        nodes.delete('second');
        observer.callback([{ target: {} }]);
        flush();
        assert.equal(guide.targetAvailable, false);
        guide.previous();
        flush();
        assert.equal(guide.targetAvailable, true);
        assert.equal(focus, 'next');
        guide.next();
        flush();
        guide.next();
        assert.equal(guide.open, false);
        assert.equal(focus, 'trigger');
        assert.equal(observer.disconnected, true);
        assert.equal(listeners.size, 0);
        assert.deepEqual(events, [['architect:guide-path:finish', { name: 'review' }]]);
    } finally {
        for (const [key, value] of Object.entries(saved)) {
            if (value === undefined) delete globalThis[key];
            else globalThis[key] = value;
        }
    }
});
