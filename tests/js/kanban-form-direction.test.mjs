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
