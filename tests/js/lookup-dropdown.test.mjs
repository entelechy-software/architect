import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectCombobox(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectCombobox;`)();

test('lookup opens in the top layer, anchors to the trigger, and cleans up listeners', () => {
    const previous = globalThis.window;
    const added = [];
    const removed = [];
    globalThis.window = {
        innerWidth: 800, innerHeight: 600,
        addEventListener: (...args) => added.push(args),
        removeEventListener: (...args) => removed.push(args),
    };
    try {
        let shown = false;
        const dropdown = {
            style: {}, offsetHeight: 200,
            matches: () => shown,
            showPopover: () => { shown = true; },
            hidePopover: () => { shown = false; },
        };
        const component = factory({ wireField: 'formData.member', url: '/search' });
        component.$refs = {
            dropdown,
            trigger: { getBoundingClientRect: () => ({ left: 100, top: 450, bottom: 490, width: 300 }) },
        };
        component.init();
        component.open = true;
        component.syncDropdown();
        assert.equal(shown, true);
        assert.equal(dropdown.style.top, '246px');
        assert.equal(dropdown.style.width, '300px');
        assert.equal(dropdown.style.left, '100px');
        component.closeDropdown();
        component.syncDropdown();
        assert.equal(shown, false);
        component.destroy();
        assert.deepEqual(removed, added);
    } finally {
        if (previous === undefined) delete globalThis.window;
        else globalThis.window = previous;
    }
});
