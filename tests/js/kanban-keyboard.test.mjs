import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectKanbanMove as move } from '../../resources/js/components/architectKanbanMove.js';

// Three columns holding 2, 0 and 3 cards once the moving card is out of the way.
const sizes = [2, 0, 3];

test('Alt+Left/Right moves to the neighbouring column, keeping the row where it fits', () => {
    assert.deepEqual(move('ArrowRight', 0, 1, sizes), { column: 1, row: 0 });
    assert.deepEqual(move('ArrowRight', 1, 0, sizes), { column: 2, row: 0 });
    assert.deepEqual(move('ArrowLeft', 2, 2, sizes), { column: 1, row: 0 });
    assert.deepEqual(move('ArrowLeft', 2, 1, [2, 5, 3]), { column: 1, row: 1 });
});

test('moves past the first or last column are ignored', () => {
    assert.equal(move('ArrowLeft', 0, 0, sizes), null);
    assert.equal(move('ArrowRight', 2, 0, sizes), null);
});

test('Alt+Up/Down reorders within the column and stops at its ends', () => {
    assert.deepEqual(move('ArrowUp', 2, 2, sizes), { column: 2, row: 1 });
    assert.equal(move('ArrowUp', 2, 0, sizes), null);
    assert.deepEqual(move('ArrowDown', 2, 2, sizes), { column: 2, row: 3 });
    assert.equal(move('ArrowDown', 2, 3, sizes), null);
});

test('other keys are ignored', () => {
    assert.equal(move('Enter', 0, 0, sizes), null);
    assert.equal(move('Tab', 0, 0, sizes), null);
});

test('RTL horizontal keys follow visual columns, while vertical moves stay unchanged', () => {
    assert.deepEqual(move('ArrowLeft', 0, 1, sizes, true), { column: 1, row: 0 });
    assert.deepEqual(move('ArrowRight', 2, 1, sizes, true), { column: 1, row: 0 });
    assert.equal(move('ArrowRight', 0, 0, sizes, true), null);
    assert.equal(move('ArrowLeft', 2, 0, sizes, true), null);
    assert.deepEqual(move('ArrowDown', 2, 2, sizes, true), { column: 2, row: 3 });
});
