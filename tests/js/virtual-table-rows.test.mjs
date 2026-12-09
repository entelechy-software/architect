import { beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { createArchitectVirtualTableRows, registerArchitectVirtualTableRows } from '../../resources/js/components/architectVirtualTableRows.js';

let observers;
let frames;

class MutationObserverStub {
    constructor(callback) {
        this.callback = callback;
        this.records = [];
        observers.push(this);
    }

    observe() {}

    disconnect() {}

    takeRecords() {
        return this.records.splice(0);
    }

    trigger() {
        this.callback([]);
    }
}

class FakeNode {
    constructor(tagName = 'tbody', dataset = {}) {
        this.tagName = tagName.toUpperCase();
        this.dataset = dataset;
        this.children = [];
        this.parentNode = null;
        this.style = {};
        this.attributes = {};
        this.classes = new Set();
        this.classList = {
            add: (value) => this.classes.add(value),
            remove: (value) => this.classes.delete(value),
            contains: (value) => this.classes.has(value),
        };
        this.listeners = new Map();
        this.clientHeight = 480;
        this.scrollTop = 0;
        this.closestTable = null;
    }

    get firstChild() {
        return this.children[0] ?? null;
    }

    get firstElementChild() {
        return this.children[0] ?? null;
    }

    get nextElementSibling() {
        if (!this.parentNode) return null;
        const index = this.parentNode.children.indexOf(this);
        return this.parentNode.children[index + 1] ?? null;
    }

    get childCount() {
        return this.children.length;
    }

    append(...nodes) {
        for (const node of nodes) {
            if (node.parentNode) node.remove();
            node.parentNode = this;
            this.children.push(node);
        }
    }

    insertBefore(node, reference) {
        if (node === reference) return node;
        if (node.parentNode) node.remove();
        const index = reference ? this.children.indexOf(reference) : -1;
        node.parentNode = this;
        this.children.splice(index < 0 ? this.children.length : index, 0, node);
        return node;
    }

    remove() {
        if (!this.parentNode) return;
        if (globalThis.document?.activeElement && this.contains(globalThis.document.activeElement)) {
            globalThis.document.activeElement = globalThis.document.body;
        }
        const index = this.parentNode.children.indexOf(this);
        if (index >= 0) this.parentNode.children.splice(index, 1);
        this.parentNode = null;
    }

    querySelectorAll(selector) {
        if (selector === ':scope > tr[data-arch-windowed-row]') {
            return this.children.filter((child) => child.dataset.archWindowedRow !== undefined);
        }
        return [];
    }

    closest(selector) {
        if (selector === '.arch-table-wrap') return this.closestTable;
        if (selector === 'tr[data-arch-windowed-row]') {
            if (this.dataset.archWindowedRow !== undefined) return this;
            return this.row ?? null;
        }
        return null;
    }

    contains(node) {
        return this === node || node?.row === this || this.children.some((child) => child.contains(node));
    }

    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }

    getAttribute(name) {
        return this.attributes[name] ?? null;
    }

    matches(selector) {
        return selector === 'input' && this.tagName === 'INPUT';
    }

    focus() {
        globalThis.document.activeElement = this;
    }

    addEventListener(name, callback) {
        this.listeners.set(name, callback);
    }

    removeEventListener(name) {
        this.listeners.delete(name);
    }
}

function makeRows(count, start = 1) {
    return Array.from({ length: count }, (_, index) => {
        const row = new FakeNode('tr', {
            archWindowedRow: '',
            archWindowedKey: String(start + index),
        });
        row.dataset.selected = index === 0 ? 'true' : 'false';
        return row;
    });
}

function makeTable(rows) {
    const scroll = new FakeNode('div');
    scroll.clientHeight = 480;
    scroll.scrollTop = 0;
    const tbody = new FakeNode('tbody');
    tbody.closestTable = scroll;
    tbody.append(...rows);
    const component = createArchitectVirtualTableRows({ rowHeight: 48, overscan: 8, maxVisibleRows: 40 });
    component.mount(tbody, 9);
    flushFrames();
    return { component, tbody, scroll };
}

function flushFrames() {
    while (frames.length > 0) frames.shift()();
}

beforeEach(() => {
    observers = [];
    frames = [];
    globalThis.MutationObserver = MutationObserverStub;
    globalThis.requestAnimationFrame = (callback) => {
        frames.push(callback);
        return frames.length;
    };
    globalThis.cancelAnimationFrame = () => {};
    globalThis.CSS = { escape: (value) => value };
    globalThis.document = {
        body: new FakeNode('body'),
        activeElement: null,
        createElement: (tag) => new FakeNode(tag),
    };
});

test('registers the Alpine virtual-table data component', () => {
    let registered;
    registerArchitectVirtualTableRows({ data: (name, factory) => { registered = { name, factory }; } });
    assert.equal(registered.name, 'architectVirtualTableRows');
    assert.equal(typeof registered.factory, 'function');
});

test('mount defers row removal until Alpine has initialized the rendered rows', () => {
    const rows = makeRows(500);
    const scroll = new FakeNode('div');
    const tbody = new FakeNode('tbody');
    tbody.closestTable = scroll;
    tbody.append(...rows);
    const component = createArchitectVirtualTableRows({ rowHeight: 48, overscan: 8, maxVisibleRows: 40 });

    component.mount(tbody, 9);

    assert.equal(tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]').length, 500);
    flushFrames();
    assert.equal(tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]').length, 18);
});

test('a 500-row page attaches only the viewport window, overscan and spacers', () => {
    const { component, tbody } = makeTable(makeRows(500));

    const attachedRows = tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]');
    assert.equal(component._rows.length, 500);
    assert.equal(attachedRows.length, 18);
    assert.equal(tbody.children.length, 20);
    assert.equal(component._topSpacer.firstElementChild.style.height, '0px');
    assert.equal(component._bottomSpacer.firstElementChild.style.height, `${482 * 48}px`);

    component._scroll.scrollTop = 100 * 48;
    component.updateWindow();
    assert.equal(tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]').length, 26);
    assert.equal(component._topSpacer.firstElementChild.style.height, `${92 * 48}px`);
    assert.equal(component._bottomSpacer.firstElementChild.style.height, `${382 * 48}px`);
});

test('selected rows and the focused row remain stable as the window moves', () => {
    const rows = makeRows(500);
    const { component, tbody, scroll } = makeTable(rows);
    const selectedRow = rows[0];
    const focusedControl = new FakeNode('input');
    focusedControl.row = selectedRow;
    globalThis.document.activeElement = focusedControl;

    scroll.scrollTop = 200 * 48;
    component.updateWindow();

    assert.equal(selectedRow.parentNode, tbody);
    assert.equal(selectedRow.classList.contains('arch-virtual-table-row--focus-pinned'), true);
    assert.equal(selectedRow.dataset.selected, 'true');
    assert.equal(globalThis.document.activeElement, focusedControl);
    assert.equal(tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]').length, 27);
    assert.equal(tbody.children.at(-1), selectedRow);

    globalThis.document.activeElement = globalThis.document.body;
    component.updateWindow();
    assert.equal(selectedRow.parentNode, null);
});

test('a Livewire page update replaces cached rows and remeasures the current page', () => {
    const { component, tbody } = makeTable(makeRows(500));
    const updatedRows = makeRows(500, 501);
    for (const child of [...tbody.children]) child.remove();
    tbody.append(...updatedRows);

    observers[0].trigger();
    flushFrames();

    assert.equal(component._rows.length, 500);
    assert.equal(component._rows[0].dataset.archWindowedKey, '501');
    assert.equal(tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]').length, 18);
});

test('a Livewire update is synchronized when a scroll frame is already scheduled', () => {
    const { component, tbody, scroll } = makeTable(makeRows(500));
    const updatedRows = makeRows(500, 501);
    scroll.scrollTop = 100 * 48;
    component.onScroll();
    for (const child of [...tbody.children]) child.remove();
    tbody.append(...updatedRows);

    observers[0].trigger();
    flushFrames();

    assert.equal(component._rows[0].dataset.archWindowedKey, '501');
    assert.equal(component._lastFirst, 92);
    assert.equal(tbody.querySelectorAll(':scope > tr[data-arch-windowed-row]').length, 26);
});

test('empty result updates remove virtual spacers without replacing the empty-state row', () => {
    const { component, tbody } = makeTable(makeRows(10));
    for (const row of [...component._rows]) row.remove();
    const emptyState = new FakeNode('tr');
    tbody.append(emptyState);

    observers[0].trigger();
    flushFrames();

    assert.equal(component._rows.length, 0);
    assert.equal(component._topSpacer, null);
    assert.deepEqual(tbody.children, [emptyState]);
});
