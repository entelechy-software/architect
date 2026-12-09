import { test } from 'node:test';
import assert from 'node:assert/strict';
import { applyReadOnly } from '../../resources/js/components/architectReadOnly.js';

function control(tagName, attributes = {}) {
    const attrs = { ...attributes };
    return {
        tagName, readOnly: false, disabled: false, attrs,
        getAttribute: (name) => attrs[name] ?? null,
        setAttribute: (name, value) => { attrs[name] = value; },
        hasAttribute: (name) => name in attrs,
    };
}

test('text stays readable while other controls and widgets become inoperable', () => {
    const text = control('INPUT', { type: 'text' });
    const area = control('TEXTAREA');
    const box = control('INPUT', { type: 'checkbox' });
    const hidden = control('INPUT', { type: 'hidden' });
    const select = control('SELECT');
    const button = control('BUTTON');
    const editor = control('DIV', { contenteditable: 'true' });
    const widget = control('DIV', { tabindex: '0' });
    applyReadOnly({ querySelectorAll: () => [text, area, box, hidden, select, button, editor, widget] });

    assert.equal(text.readOnly, true);
    assert.equal(text.disabled, false);
    assert.equal(area.attrs['aria-readonly'], 'true');
    assert.equal(box.disabled, true);
    assert.equal(hidden.disabled, false);
    assert.equal(select.disabled, true);
    assert.equal(button.disabled, true);
    assert.equal(editor.attrs.contenteditable, 'false');
    assert.equal(widget.attrs['aria-disabled'], 'true');
});
