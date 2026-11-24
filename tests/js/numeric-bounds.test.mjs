import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/numericBounds.js', import.meta.url), 'utf8');
const { architectNumericBounds } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

function input(value, min = '0', max = '100') {
    return { value, min, max, get valueAsNumber() { return this.value === '' ? NaN : Number(this.value); } };
}

test('decimal precision trims excess digits without floating-point rounding', () => {
    const component = architectNumericBounds({ decimals: 2, precisionMessage: 'Two places' });
    for (const [value, expected] of [['1.234', '1.23'], ['-1.239', '-1.23'], ['1.005', '1.00'], ['0.000', '0.00'], ['.123', '0.12'], ['1e-3', '0.00'], ['1e-999999', '0.00'], ['0e999999', '0.00'], ['1.234e2', '123.4']]) {
        const field = input(value, '', '');
        component.enforce(field);
        assert.equal(field.value, expected);
        assert.equal(component.message, 'Two places');
    }
    for (const value of ['', '1', '1.2', '1.23']) {
        const field = input(value, '', '');
        component.enforce(field);
        assert.equal(field.value, value);
        assert.equal(component.message, '');
    }
    const integer = architectNumericBounds({ decimals: 0, precisionMessage: 'Whole number' });
    const field = input('1.99', '', '');
    integer.enforce(field);
    assert.equal(field.value, '1');
});

test('typing and paste cannot leave a percentage above its maximum', () => {
    const bounds = architectNumericBounds({ minMessage: 'Minimum', maxMessage: 'Maximum' });
    for (const value of ['101', '123456', '1e3']) {
        const field = input(value);
        bounds.enforce(field);
        assert.equal(field.value, '100');
        assert.equal(bounds.message, 'Maximum');
    }
    for (const value of ['', '0', '99.5', '100']) {
        const field = input(value);
        bounds.enforce(field);
        assert.equal(field.value, value);
        assert.equal(bounds.message, '');
    }
});

test('minimum enforcement allows partial editing and respects custom and negative bounds', () => {
    const bounds = architectNumericBounds({ minMessage: 'Minimum', maxMessage: 'Maximum' });
    const field = input('1', '10', '50.5');
    bounds.enforce(field);
    assert.equal(field.value, '1');
    bounds.enforce(field, true);
    assert.equal(field.value, '10');
    assert.equal(bounds.message, 'Minimum');
    const negative = input('-15', '-20', '-5');
    bounds.enforce(negative);
    assert.equal(negative.value, '-15');
    const overflow = input('51', '10', '50.5');
    bounds.enforce(overflow);
    assert.equal(overflow.value, '50.5');
    const belowZero = input('-1');
    bounds.enforce(belowZero);
    assert.equal(belowZero.value, '0');
});

test('currency preserves decimal amounts and does not invent missing bounds', () => {
    const bounds = architectNumericBounds({ minMessage: 'Minimum', maxMessage: 'Maximum' });
    const unlimited = input('1000000.25', '0', '');
    bounds.enforce(unlimited, true);
    assert.equal(unlimited.value, '1000000.25');
    const unboundedNegative = input('-10.25', '', '');
    bounds.enforce(unboundedNegative, true);
    assert.equal(unboundedNegative.value, '-10.25');
    const capped = input('250.76', '0', '250.75');
    bounds.enforce(capped);
    assert.equal(capped.value, '250.75');
    assert.equal(bounds.message, 'Maximum');
});
