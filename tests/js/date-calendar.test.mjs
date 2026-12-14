import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    architectDateCalendarClamp, architectDateCalendarDisabled, architectDateCalendarFields, architectDateCalendarSelect,
    architectDateCalendarState, architectDateCalendarWeeks,
} from '../../resources/js/components/architectDateCalendar.js';

test('a month is six weeks of seven days starting on the chosen weekday', () => {
    const weeks = architectDateCalendarWeeks(2026, 11, 1); // December 2026, Monday first
    assert.equal(weeks.length, 6);
    assert.ok(weeks.every((week) => week.length === 7));
    assert.equal(weeks[0][0].iso, '2026-11-30');
    assert.equal(weeks[0][1].iso, '2026-12-01');
    assert.equal(weeks[0][0].inMonth, false);
    assert.equal(weeks[0][1].inMonth, true);
    assert.equal(architectDateCalendarWeeks(2026, 11, 0)[0][0].iso, '2026-11-29');
});

test('a month starting on the first column has no leading days from the month before', () => {
    assert.equal(architectDateCalendarWeeks(2026, 5, 1)[0][0].iso, '2026-06-01'); // 1 June 2026 is a Monday
});

test('days outside the allowed range, listed days and disabled weekdays cannot be chosen', () => {
    const rules = { min: '2026-12-02', max: '2026-12-20', disabled: ['2026-12-10'], disabledWeekdays: [0] };
    assert.equal(architectDateCalendarDisabled('2026-12-01', rules), true);
    assert.equal(architectDateCalendarDisabled('2026-12-21', rules), true);
    assert.equal(architectDateCalendarDisabled('2026-12-10', rules), true);
    assert.equal(architectDateCalendarDisabled('2026-12-13', rules), true, 'a Sunday');
    assert.equal(architectDateCalendarDisabled('2026-12-14', rules), false);
    assert.equal(architectDateCalendarClamp('2026-11-01', rules), '2026-12-02');
    assert.equal(architectDateCalendarClamp('2027-01-01', rules), '2026-12-20');
});

test('single choice replaces; multiple choice toggles and stays sorted', () => {
    assert.equal(architectDateCalendarSelect('2026-12-01', '2026-12-05', 'single'), '2026-12-05');
    let value = [];
    value = architectDateCalendarSelect(value, '2026-12-09', 'multiple');
    value = architectDateCalendarSelect(value, '2026-12-03', 'multiple');
    assert.deepEqual(value, ['2026-12-03', '2026-12-09']);
    assert.deepEqual(architectDateCalendarSelect(value, '2026-12-03', 'multiple'), ['2026-12-09']);
});

test('a range starts, ends on or after the start, and restarts otherwise', () => {
    let value = { start: null, end: null };
    value = architectDateCalendarSelect(value, '2026-12-05', 'range');
    assert.deepEqual(value, { start: '2026-12-05', end: null });
    assert.deepEqual(architectDateCalendarSelect(value, '2026-12-08', 'range'), { start: '2026-12-05', end: '2026-12-08' });
    assert.deepEqual(architectDateCalendarSelect(value, '2026-12-05', 'range'), { start: '2026-12-05', end: '2026-12-05' });
    assert.deepEqual(architectDateCalendarSelect(value, '2026-12-02', 'range'), { start: '2026-12-02', end: null }, 'earlier day starts again');
    assert.deepEqual(architectDateCalendarSelect({ start: '2026-12-05', end: '2026-12-08' }, '2026-12-20', 'range'), { start: '2026-12-20', end: null }, 'after a complete range');
});

test('a range cannot span a disabled day', () => {
    const rules = { disabled: ['2026-12-07'] };
    assert.deepEqual(architectDateCalendarSelect({ start: '2026-12-05', end: null }, '2026-12-09', 'range', rules), { start: '2026-12-09', end: null });
    assert.deepEqual(architectDateCalendarSelect({ start: '2026-12-05', end: null }, '2026-12-06', 'range', rules), { start: '2026-12-05', end: '2026-12-06' });
});

test('range state marks the ends and the days between, including a preview before the end is chosen', () => {
    const value = { start: '2026-12-05', end: '2026-12-08' };
    assert.deepEqual(architectDateCalendarState('2026-12-05', value, 'range'), { selected: true, start: true, end: false, between: false });
    assert.equal(architectDateCalendarState('2026-12-06', value, 'range').between, true);
    assert.equal(architectDateCalendarState('2026-12-08', value, 'range').end, true);
    assert.equal(architectDateCalendarState('2026-12-09', value, 'range').between, false);
    const open = { start: '2026-12-05', end: null };
    assert.equal(architectDateCalendarState('2026-12-06', open, 'range', '2026-12-08').between, true);
    assert.equal(architectDateCalendarState('2026-12-06', open, 'range', '2026-12-02').between, false, 'a preview before the start shows nothing');
});

test('the form fields are one date, a list, or the two ends of a range', () => {
    assert.deepEqual(architectDateCalendarFields('2026-12-05', 'single'), [['', '2026-12-05']]);
    assert.deepEqual(architectDateCalendarFields(null, 'single'), []);
    assert.deepEqual(architectDateCalendarFields(['2026-12-03', '2026-12-09'], 'multiple'), [['[]', '2026-12-03'], ['[]', '2026-12-09']]);
    assert.deepEqual(architectDateCalendarFields({ start: '2026-12-05', end: null }, 'range'), [['[start]', '2026-12-05']]);
    assert.deepEqual(architectDateCalendarFields({ start: '2026-12-05', end: '2026-12-08' }, 'range'), [['[start]', '2026-12-05'], ['[end]', '2026-12-08']]);
});
