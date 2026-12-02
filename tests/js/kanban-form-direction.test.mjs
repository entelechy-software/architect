import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectKanbanMove } from '../../resources/js/components/architectKanbanMove.js';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectKanbanBoard(');
const factory = new Function('architectKanbanMove', `${source.slice(start, source.indexOf('\n/**', start))}; return architectKanbanBoard;`)(architectKanbanMove);

test('form board direction option follows inherited direction and syncs the moved card', () => {
    const previous = globalThis.getComputedStyle;
    let direction = 'rtl';
    globalThis.getComputedStyle = () => ({ direction });
    try {
        const columns = ['first', 'second'].map((name) => ({
            dataset: { columnItems: name },
            children: [],
            closest: () => ({ dataset: { column: name } }),
            insertBefore(card, reference) {
                card.parentElement.children.splice(card.parentElement.children.indexOf(card), 1);
                card.parentElement = this;
                this.children.splice(reference ? this.children.indexOf(reference) : this.children.length, 0, card);
            },
        }));
        const card = { dataset: { item: 'a' }, textContent: 'A', parentElement: columns[0], focus() { this.focused = true; } };
        columns[0].children.push(card);
        const calls = [];
        const board = factory({ wireField: 'formData.board', directionAwareKeyboard: true });
        board.boardEl = { querySelectorAll: () => columns };
        board.statusEl = {};
        board.$wire = { set: (...args) => calls.push(args) };
        const press = (key) => board.onCardKey(card, { altKey: true, key, preventDefault() {} });
        press('ArrowLeft');
        assert.deepEqual(calls.at(-1), ['formData.board', { first: [], second: ['a'] }]);
        assert.equal(card.focused, true);
        assert.match(board.statusEl.textContent, /second/);
        direction = 'ltr';
        press('ArrowLeft');
        assert.deepEqual(calls.at(-1), ['formData.board', { first: ['a'], second: [] }]);
    } finally {
        globalThis.getComputedStyle = previous;
    }
});

test('form board uses translated instructions and move templates without interpreting card text as markup', () => {
    const previous = globalThis.document;
    globalThis.document = {
        createElement: () => ({ dataset: {}, setAttribute(name, value) { this[name] = value; }, addEventListener() {} }),
    };
    try {
        const board = factory({
            wireField: 'board',
            items: { a: '<b>Alpha</b>' },
            messages: { instructions: 'Custom instruction', moved: ':column | :item | :position/:total' },
        });
        const card = board.buildCard('a');
        assert.equal(card['aria-description'], 'Custom instruction');
        assert.equal(card.textContent, '<b>Alpha</b>');
        const first = { dataset: { columnItems: 'first' }, children: [card] };
        const second = {
            dataset: { columnItems: 'second' },
            children: [],
            closest: () => ({ dataset: { column: 'Done' } }),
            insertBefore(item) { first.children.splice(0, 1); this.children.push(item); item.parentElement = this; },
        };
        card.parentElement = first;
        card.focus = () => {};
        board.boardEl = { querySelectorAll: () => [first, second] };
        board.statusEl = {};
        board.$wire = { set() {} };
        board.onCardKey(card, { altKey: true, key: 'ArrowRight', preventDefault() {} });
        assert.equal(board.statusEl.textContent, 'Done | <b>Alpha</b> | 1/1');
    } finally {
        globalThis.document = previous;
    }
});
