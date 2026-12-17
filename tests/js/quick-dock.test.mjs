import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectQuickDock, quickDockSpace } from '../../resources/js/components/architectQuickDock.js';

test('the space a dock needs is its height plus its gap above the bottom of the viewport', () => {
    assert.equal(quickDockSpace({ height: 90, bottom: 884 }, 900), 106);
    assert.equal(quickDockSpace({ height: 40.2, bottom: 900 }, 900), 41);
    assert.equal(quickDockSpace({ height: 0, bottom: 0 }, 900), 0, 'a hidden dock needs nothing');
    assert.equal(quickDockSpace(null, 900), 0);
});

function fakePage() {
    const style = new Map();
    const body = [];
    const document = {
        documentElement: { style: { setProperty: (k, v) => style.set(k, v), removeProperty: (k) => style.delete(k) } },
        body: { appendChild: (el) => { body.push(el); el.isConnected = true; } },
        createElement: () => {
            const el = { style: {}, attributes: {}, isConnected: false, setAttribute(k, v) { this.attributes[k] = v; } };
            el.remove = () => { body.splice(body.indexOf(el), 1); el.isConnected = false; };
            return el;
        },
    };
    globalThis.document = document;
    globalThis.window = { innerHeight: 900, addEventListener() {}, removeEventListener() {} };
    return { style, body };
}

function mount(rect) {
    const dock = architectQuickDock();
    dock.$el = { getBoundingClientRect: () => rect };
    dock.init();
    return dock;
}

test('a dock reserves room at the end of the page and gives it back when it goes', () => {
    const page = fakePage();

    const first = mount({ height: 90, bottom: 884 });
    assert.equal(page.body.length, 1, 'one spacer is added');
    assert.equal(page.body[0].style.height, '106px');
    assert.equal(page.body[0].attributes['aria-hidden'], 'true');
    assert.equal(page.style.get('--arch-quick-dock-space'), '106px');

    const second = mount({ height: 200, bottom: 884 });
    assert.equal(page.body.length, 1, 'docks share one spacer');
    assert.equal(page.body[0].style.height, '216px', 'the tallest dock wins');

    second.destroy();
    assert.equal(page.body[0].style.height, '106px');

    first.destroy();
    assert.equal(page.body.length, 0, 'the spacer goes with the last dock');
    assert.equal(page.style.has('--arch-quick-dock-space'), false);
});
