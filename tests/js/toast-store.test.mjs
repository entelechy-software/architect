import { test } from 'node:test';
import assert from 'node:assert/strict';

/** window.architectToast reaches the toast container the toast manager renders, which listens for architect:toast:show. */
test('architectToast shows its toast through the toast manager container when it is on the page', async () => {
    const events = [];
    const added = [];
    globalThis.window = {
        dispatchEvent: (event) => events.push(event),
        Alpine: { store: () => ({ add: (toast) => added.push(toast) }) },
    };
    globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init.detail; } };
    let container = { className: 'arch-toast-container' };
    globalThis.document = { querySelector: (selector) => (selector === '.arch-toast-container' ? container : null) };

    try {
        const { default: architectToast } = await import('../../resources/js/components/toastStore.js');

        architectToast.success('Saved.');
        architectToast.info('Not yet available.', 'Audit Trail', { timeOut: 0 });
        assert.deepEqual(events.map((event) => [event.type, event.detail.toast]), [
            ['architect:toast:show', { message: 'Saved.', severity: 'success', dismissAfter: 4000, dismissible: true }],
            ['architect:toast:show', { message: 'Audit Trail: Not yet available.', severity: 'info', dismissAfter: 0, dismissible: true }],
        ]);
        assert.deepEqual(added, []);

        // Without the toast manager, a host that renders the store still gets the toast.
        container = null;
        architectToast.error('Failed.');
        assert.equal(events.length, 2);
        assert.equal(added.length, 1);
        assert.equal(added[0].message, 'Failed.');
    } finally {
        delete globalThis.window;
        delete globalThis.document;
        delete globalThis.CustomEvent;
    }
});
