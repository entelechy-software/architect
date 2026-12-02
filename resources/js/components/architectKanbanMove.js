/**
 * Works out where a kanban card lands for an Alt+arrow key press. `sizes` holds the number of cards in
 * each column once the moving card has been taken out. Returns {column, row} or null at an edge.
 *
 * @param {string}        key
 * @param {number}        column  Current column index.
 * @param {number}        row     Current row index.
 * @param {Array<number>} sizes
 * @param {boolean}       rtl     Whether columns run right to left.
 * @returns {{column: number, row: number}|null}
 */
export function architectKanbanMove(key, column, row, sizes, rtl = false) {
    switch (key) {
        case 'ArrowLeft':
        case 'ArrowRight': {
            const target = column + (key === 'ArrowLeft' ? -1 : 1) * (rtl ? -1 : 1);
            if (target < 0 || target >= sizes.length) return null;

            return { column: target, row: Math.min(row, sizes[target]) };
        }
        case 'ArrowUp':
            return row > 0 ? { column, row: row - 1 } : null;
        case 'ArrowDown':
            return row < sizes[column] ? { column, row: row + 1 } : null;
        default:
            return null;
    }
}
