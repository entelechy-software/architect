import { beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { createArchitectFixedTableColumns, registerArchitectFixedTableColumns } from '../../resources/js/components/architectFixedTableColumns.js';

let table;
let headers;
let cells;

class FakeCell {
    constructor(key, edge, width) {
        this.dataset = { archFixedColumn: key };
        this.edge = edge;
        this.width = width;
        this.display = 'table-cell';
        this.values = new Map();
        this.classList = {
            contains: (name) => name === `arch-table-column--fixed-${this.edge}`,
        };
        this.style = {
            getPropertyValue: (name) => this.values.get(name) ?? '',
            setProperty: (name, value) => this.values.set(name, value),
        };
    }

    getBoundingClientRect() {
        return { width: this.width };
    }
}

beforeEach(() => {
    headers = [
        new FakeCell('name', 'start', 100),
        new FakeCell('group', 'start', 80),
        new FakeCell('summary', 'end', 60),
        new FakeCell('id', 'end', 40),
    ];
    cells = headers.map((header) => new FakeCell(header.dataset.archFixedColumn, header.edge, 0));
    table = {
        direction: 'ltr',
        querySelector: () => ({}),
        querySelectorAll: (selector) => {
            if (selector === 'thead th[data-arch-fixed-column]') return headers;
            if (selector === '[data-arch-fixed-column]') return [...headers, ...cells];
            return [];
        },
        closest: () => null,
    };
    globalThis.getComputedStyle = (element) => ({
        display: element.display ?? 'table-cell',
        direction: table.direction,
    });
});

test('registers the Alpine fixed-table-columns component', () => {
    let registered;
    registerArchitectFixedTableColumns({ data: (name, factory) => { registered = { name, factory }; } });

    assert.equal(registered.name, 'architectFixedTableColumns');
    assert.equal(typeof registered.factory, 'function');
});

test('stacks multiple fixed columns on both logical edges in LTR', () => {
    const component = createArchitectFixedTableColumns();
    component.mount(table);

    assert.equal(headers[0].style.getPropertyValue('--arch-fixed-offset'), '0px');
    assert.equal(headers[1].style.getPropertyValue('--arch-fixed-offset'), '100px');
    assert.equal(headers[3].style.getPropertyValue('--arch-fixed-offset'), '0px');
    assert.equal(headers[2].style.getPropertyValue('--arch-fixed-offset'), '40px');
    assert.equal(cells[1].style.getPropertyValue('--arch-fixed-offset'), '100px');
});

test('reverses logical edge stacking in RTL and ignores hidden columns', () => {
    table.direction = 'rtl';
    const component = createArchitectFixedTableColumns();
    component.mount(table);

    assert.equal(headers[1].style.getPropertyValue('--arch-fixed-offset'), '0px');
    assert.equal(headers[0].style.getPropertyValue('--arch-fixed-offset'), '80px');
    assert.equal(headers[2].style.getPropertyValue('--arch-fixed-offset'), '0px');
    assert.equal(headers[3].style.getPropertyValue('--arch-fixed-offset'), '60px');
    assert.equal(cells[3].style.getPropertyValue('--arch-fixed-offset'), '60px');

    headers[0].display = 'none';
    component.updateOffsets();

    assert.equal(headers[1].style.getPropertyValue('--arch-fixed-offset'), '0px');
    assert.equal(cells[1].style.getPropertyValue('--arch-fixed-offset'), '0px');
});
