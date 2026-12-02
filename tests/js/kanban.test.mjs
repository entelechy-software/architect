import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectKanban, architectKanbanRestore, architectKanbanSnapshot } from '../../resources/js/components/architectKanban.js';

// A stand-in board: columns hold card objects; the few queries the component makes are answered directly.
function fakeBoard(layout) {
    const columns = Object.entries(layout).map(([value, ids]) => {
        const column = {
            dataset: { kanbanCards: value },
            cards: [],
            querySelectorAll: () => column.cards,
            appendChild(el) {
                el.parent?.cards.splice(el.parent.cards.indexOf(el), 1);
                el.parent = column;
                column.cards.push(el);
            },
            insertBefore(el, ref) {
                el.parent?.cards.splice(el.parent.cards.indexOf(el), 1);
                el.parent = column;
                column.cards.splice(ref ? column.cards.indexOf(ref) : column.cards.length, 0, el);
            },
            closest: () => ({ dataset: { title: value } }),
        };
        ids.forEach((id) => {
            const card = { dataset: { kanbanId: id, kanbanLabel: `Card ${id}` }, parent: column };
            Object.defineProperty(card, 'parentElement', { get: () => card.parent });
            column.cards.push(card);
        });

        return column;
    });

    const counts = columns.map((column) => ({ textContent: '', column }));
    const board = {
        columns,
        counts,
        querySelectorAll(selector) {
            if (selector === '[data-kanban-cards]') return columns;
            if (selector === '[data-kanban-id]') return columns.flatMap((c) => c.cards);
            if (selector === '[data-kanban-column]') return counts.map((c) => ({ querySelector: (s) => (s === '[data-kanban-count]' ? c : c.column) }));
            return [];
        },
    };

    return board;
}

const layout = () => ({ lead: ['1', '2'], qualified: ['3'], won: [] });

function mount(options) {
    const board = fakeBoard(layout());
    const status = { textContent: '' };
    const c = architectKanban({ disabled: true, ...options });
    c.board = board;
    c.$refs = { status };

    return { c, board, status };
}

const ids = (board) => Object.fromEntries(board.columns.map((col) => [col.dataset.kanbanCards, col.cards.map((card) => card.dataset.kanbanId)]));

test('a snapshot records which cards are in which column', () => {
    assert.deepEqual(architectKanbanSnapshot(fakeBoard(layout())), layout());
});

test('restore puts every card back, across columns', () => {
    const board = fakeBoard(layout());
    const snapshot = architectKanbanSnapshot(board);
    const [lead, , won] = board.columns;
    won.appendChild(lead.cards[0]);

    architectKanbanRestore(board, snapshot);

    assert.deepEqual(ids(board), layout());
});

test('a card dropped in another column is sent with its column and position', async () => {
    const sent = [];
    const { c, board } = mount({ onMove: async (...args) => { sent.push(args); } });
    c.before = architectKanbanSnapshot(board);
    const card = board.columns[0].cards[1];
    board.columns[1].insertBefore(card, board.columns[1].cards[0]);

    await c.commit(card);

    assert.deepEqual(sent, [['2', 'qualified', 0]]);
});

test('a drop that changed nothing is not sent', async () => {
    const sent = [];
    const { c, board } = mount({ reorder: true, onMove: async () => { sent.push(1); } });
    c.before = architectKanbanSnapshot(board);

    await c.commit(board.columns[0].cards[0]);

    assert.equal(sent.length, 0);
});

test('without reorder a drop inside the same column is not sent and the card goes back', async () => {
    const sent = [];
    const { c, board } = mount({ reorder: false, onMove: async () => { sent.push(1); } });
    c.before = architectKanbanSnapshot(board);
    board.columns[0].insertBefore(board.columns[0].cards[1], board.columns[0].cards[0]);

    await c.commit(board.columns[0].cards[0]);

    assert.equal(sent.length, 0);
    assert.deepEqual(ids(board), layout());
});

test('with reorder a drop inside the same column is sent', async () => {
    const sent = [];
    const { c, board } = mount({ reorder: true, onMove: async (...args) => { sent.push(args); } });
    c.before = architectKanbanSnapshot(board);
    const card = board.columns[0].cards[1];
    board.columns[0].insertBefore(card, board.columns[0].cards[0]);

    await c.commit(card);

    assert.deepEqual(sent, [['2', 'lead', 0]]);
});

test('a refused move puts every card back, announces it and asks for a fresh render', async () => {
    let refreshed = 0;
    const { c, board, status } = mount({ onMove: async () => false, onFailed: () => { refreshed++; }, messages: { failed: ':item could not be moved' } });
    c.before = architectKanbanSnapshot(board);
    const card = board.columns[0].cards[0];
    board.columns[2].appendChild(card);

    await c.commit(card);

    assert.deepEqual(ids(board), layout());
    assert.equal(status.textContent, 'Card 1 could not be moved');
    assert.equal(refreshed, 1);
});

test('a request that throws also restores the board', async () => {
    const { c, board } = mount({ onMove: async () => { throw new Error('500'); } });
    c.before = architectKanbanSnapshot(board);
    const card = board.columns[0].cards[0];
    board.columns[1].appendChild(card);

    await c.commit(card);

    assert.deepEqual(ids(board), layout());
});

test('a destroyed board ignores a late answer', async () => {
    const { c, board } = mount({ onMove: async () => false });
    c.before = architectKanbanSnapshot(board);
    const card = board.columns[0].cards[0];
    board.columns[1].appendChild(card);
    c.destroy();

    await c.commit(card);

    assert.deepEqual(ids(board).qualified, ['3', '1']);
});

test('counts follow the cards', () => {
    const { c, board } = mount({});
    board.columns[2].appendChild(board.columns[0].cards[0]);

    c.updateCounts();

    assert.deepEqual(board.counts.map((count) => count.textContent), ['1', '1', '1']);
});

test('the announcement fills in the template', () => {
    const { c, status } = mount({ messages: { moved: ':item moved to :column, position :position of :total' } });

    c.announce('moved', { item: 'Acme', column: 'Won', position: 1, total: 3 });

    assert.equal(status.textContent, 'Acme moved to Won, position 1 of 3');
});

test('direction-aware keyboard moves follow changing board direction and preserve focus', () => {
    const previous = globalThis.getComputedStyle;
    let direction = 'rtl';
    globalThis.getComputedStyle = () => ({ direction });
    try {
        const { c, board, status } = mount({ directionAwareKeyboard: true, messages: { moved: ':item :column' } });
        const card = board.columns[0].cards[0];
        card.closest = () => card;
        card.focus = () => { card.focused = true; };
        let prevented = 0;
        const press = (key) => c.onKey({ altKey: true, key, target: card, preventDefault: () => prevented++ });
        press('ArrowLeft');
        assert.deepEqual(ids(board).qualified, ['1', '3']);
        assert.equal(status.textContent, 'Card 1 qualified');
        assert.equal(card.focused, true);
        direction = 'ltr';
        press('ArrowRight');
        assert.deepEqual(ids(board).won, ['1']);
        assert.equal(prevented, 2);
        c.destroy();
    } finally {
        globalThis.getComputedStyle = previous;
    }
});

test('default keyboard behavior continues to follow column order in RTL', () => {
    const previous = globalThis.getComputedStyle;
    globalThis.getComputedStyle = () => ({ direction: 'rtl' });
    try {
        const { c, board } = mount({});
        const card = board.columns[0].cards[0];
        card.closest = () => card;
        card.focus = () => {};
        c.onKey({ altKey: true, key: 'ArrowRight', target: card, preventDefault() {} });
        assert.deepEqual(ids(board).qualified, ['1', '3']);
        c.destroy();
    } finally {
        globalThis.getComputedStyle = previous;
    }
});
