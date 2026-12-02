import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const view = await readFile(new URL('../../resources/views/components/breadcrumbs.blade.php', import.meta.url), 'utf8');
const expression = view.match(/x-data="([\s\S]*?)"\s+@click\.outside/)[1];
const createMenu = new Function(`return (${expression});`);

test('menu opens at either end, wraps movement and returns focus on close', () => {
    const previousDocument = globalThis.document;
    globalThis.document = { activeElement: null };
    try {
        const menu = createMenu();
        const items = Array.from({ length: 3 }, () => ({
            focus() { document.activeElement = this; },
        }));
        const toggle = { focus() { document.activeElement = this; } };
        menu.$refs = { toggle, menu: { querySelectorAll: () => items } };
        menu.$nextTick = (callback) => callback();

        menu.showMenu(0);
        assert.equal(menu.open, true);
        assert.equal(document.activeElement, items[0]);
        menu.moveFocus(-1);
        assert.equal(document.activeElement, items[2]);
        menu.moveFocus(1);
        assert.equal(document.activeElement, items[0]);
        menu.showMenu(-1);
        assert.equal(document.activeElement, items[2]);
        menu.closeMenu();
        assert.equal(menu.open, false);
        assert.equal(document.activeElement, toggle);
    } finally {
        globalThis.document = previousDocument;
    }
});

test('an empty menu does not try to focus an absent item', () => {
    const menu = createMenu();
    menu.$refs = { menu: { querySelectorAll: () => [] } };
    menu.$nextTick = (callback) => callback();
    assert.doesNotThrow(() => menu.showMenu(0));
});

test('a deferred opening does not move focus after the menu has closed', () => {
    let callback;
    let itemFocused = false;
    const menu = createMenu();
    menu.$refs = {
        menu: { querySelectorAll: () => [{ focus: () => { itemFocused = true; } }] },
        toggle: { focus() {} },
    };
    menu.$nextTick = (fn) => { callback = fn; };
    menu.showMenu(0);
    menu.closeMenu();
    callback();
    assert.equal(itemFocused, false);
});
