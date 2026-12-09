import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerModuleTable } from '../../resources/js/components/moduleTable.js';
import { registerModuleTabs } from '../../resources/js/components/moduleTabs.js';

const tableMessages = {
    bookmarkLimit: 'Limit reached',
    bookmarkTitle: 'Bookmark title',
    bookmarkPlaceholder: 'Bookmark example',
    bookmarkButton: 'Save bookmark',
    cancelButton: 'Dismiss',
    bookmarkNameRequired: 'Name required',
    bookmarkPrompt: 'Enter name:',
    applyBookmark: '<b>Choose</b>',
    auditUnavailable: 'Audit unavailable',
    auditTitle: 'Audit',
    viewUnavailable: 'View unavailable',
    viewTitle: 'View',
    exportUnavailable: ':count exported; :count total',
    exportTitle: 'Export title',
    copyUnavailable: ':count copied',
    copyTitle: 'Copy title',
    emailUnavailable: ':count emailed',
    emailTitle: 'Email title',
    statusUnavailable: ':count statuses',
    statusTitle: 'Status title',
};

function tableHarness(options = {}) {
    let factory;
    const handlers = {};
    const store = {};
    const toasts = [];
    const calls = [];
    globalThis.localStorage = { getItem: () => null, setItem() {} };
    globalThis.Livewire = { on: (name, handler) => { handlers[name] = handler; return () => { delete handlers[name]; }; } };
    globalThis.document = { getElementById: () => null, addEventListener() {} };
    globalThis.window = {
        Alpine: { store: (name, value) => value ? Object.assign(store, value) : store },
        architectToast: { info: (...args) => toasts.push(args) },
    };
    registerModuleTable({ data: (_name, fn) => { factory = fn; } });
    const table = factory({ instanceKey: 'one', definitionMd5: 'one', messages: tableMessages, ...options });
    table.$el = {};
    table.$wire = { filters: {}, call: (...args) => { calls.push(args); } };
    return { table, handlers, toasts, calls };
}

test('bound tables announce their state on mount', () => {
    const { table, calls, handlers } = tableHarness({ toolbarBound: true });
    table.init();
    assert.deepEqual(calls, [['announceToolbarState']]);
    assert.ok(handlers['row-action:view']);
    table.$el._x_cleanups.forEach((cleanup) => cleanup());
    assert.deepEqual(handlers, {});
});

test('bookmark dialogs, fallback and placeholder use supplied translations safely', async () => {
    const { table } = tableHarness();
    let dialog;
    window.Swal = { fire: (options) => { dialog = options; return Promise.resolve({ isConfirmed: false }); } };
    table.bookmarkCurrentFilter();
    assert.equal(dialog.title, tableMessages.bookmarkTitle);
    assert.equal(dialog.inputPlaceholder, tableMessages.bookmarkPlaceholder);
    assert.equal(dialog.confirmButtonText, tableMessages.bookmarkButton);
    assert.equal(dialog.cancelButtonText, tableMessages.cancelButton);
    assert.equal(dialog.inputValidator('  '), tableMessages.bookmarkNameRequired);
    table.bookmarkedFilters = Array.from({ length: 10 }, () => ({}));
    table.bookmarkCurrentFilter();
    assert.equal(dialog.text, tableMessages.bookmarkLimit);
    delete window.Swal;
    let alertText;
    globalThis.alert = (message) => { alertText = message; };
    table.bookmarkCurrentFilter();
    assert.equal(alertText, tableMessages.bookmarkLimit);
    table.bookmarkedFilters = [];
    window.prompt = (message) => { assert.equal(message, tableMessages.bookmarkPrompt); return ' Active '; };
    table.bookmarkCurrentFilter();
    assert.equal(table.bookmarkedFilters[0].name, 'Active');

    const select = { innerHTML: 'old', children: [], appendChild(option) { this.children.push(option); }, removeEventListener() {}, addEventListener() {} };
    document.getElementById = () => select;
    document.createElement = () => ({});
    table.initBookmarkedFiltersPicker();
    assert.equal(select.innerHTML, '');
    assert.equal(select.children[0].textContent, '<b>Choose</b>');
    assert.equal(select.children[1].textContent, 'Active');
});

test('row and bulk action toasts use translations with replaceable counts', () => {
    const { table, handlers, toasts } = tableHarness();
    table.init();
    handlers['row-action:audit']({ id: 1 });
    handlers['row-action:view']({ id: 1 });
    for (const name of ['architect:export', 'architect:copy', 'architect:bulk-email', 'architect:bulk-status']) {
        handlers[name]({ ids: [1, 2, 3] });
    }
    assert.deepEqual(toasts.map(([message, title]) => [message, title]), [
        ['Audit unavailable', 'Audit'], ['View unavailable', 'View'],
        ['3 exported; 3 total', 'Export title'], ['3 copied', 'Copy title'],
        ['3 emailed', 'Email title'], ['3 statuses', 'Status title'],
    ]);
});

test('tab confirmations, navigation and switcher use setup translations', async () => {
    const listeners = {};
    const ninja = { open() { this.opened = true; } };
    const confirms = [];
    let store;
    globalThis.document = {
        addEventListener: (name, handler) => { listeners[name] = handler; },
        querySelector: (selector) => selector === 'ninja-keys' ? ninja : selector === '.arch-module-tabs' ? {} : null,
    };
    globalThis.window = {
        addEventListener() {},
        location: { href: '' },
        architectConfirm: async (...args) => { confirms.push(args); return true; },
    };
    registerModuleTabs({ store: (_name, value) => { store = value; } });
    const messages = {
        closeDirtyMessage: 'Close changes?', closeDirtyButton: 'Discard',
        openTabsSection: 'Current tabs', leaveDirtyMessage: 'Leave changes?', leaveDirtyButton: 'Leave',
    };
    const closed = [];
    const wire = { closeTab: (id) => closed.push(id) };
    await store.setup(wire, { pinnedTabs: [], persist: false, enableSwitcherPalette: true }, messages);
    store.openTabs = [{ id: 'one', label: 'One' }];
    store.markDirty('one', true);
    await store.requestClose('one', wire);
    assert.deepEqual(confirms[0], ['Close changes?', 'Discard']);
    assert.deepEqual(closed, ['one']);
    store._openSwitcherPalette(wire);
    assert.equal(ninja.data[0].section, 'Current tabs');
    assert.equal(ninja.opened, true);
    store.markDirty('one', true);
    let prevented = false;
    await listeners.click({ target: { closest: () => ({ getAttribute: () => '/next' }) }, preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
    assert.deepEqual(confirms[1], ['Leave changes?', 'Leave']);
    assert.equal(window.location.href, '/next');
    assert.equal(store.hasDirtyTabs(), false);
});
