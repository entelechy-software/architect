import test from 'node:test';
import assert from 'node:assert/strict';
import { parseClockDisplay, formatClockDisplay } from '../../resources/js/components/architectClockInput.js';

test('explicit clock formats convert midnight, noon and seconds without a date', () => {
    assert.equal(parseClockDisplay('12:00 AM', '12h', false), '00:00');
    assert.equal(parseClockDisplay('12:00 PM', '12h', false), '12:00');
    assert.equal(parseClockDisplay('1:02:03 pm', '12h', true), '13:02:03');
    assert.equal(parseClockDisplay('7:15', '24h', false), '07:15');
    assert.equal(formatClockDisplay('00:00', '12h'), '12:00 AM');
    assert.equal(formatClockDisplay('12:00:30', '12h'), '12:00:30 PM');
    assert.equal(formatClockDisplay('23:30', '24h'), '23:30');
});

test('malformed explicit input stays invalid and remains visible', () => {
    for (const [input, format, seconds] of [
        ['12:30', '12h', false],
        ['13:00 PM', '12h', false],
        ['23:60', '24h', false],
        ['23:30:10', '24h', false],
    ]) {
        const parsed = parseClockDisplay(input, format, seconds);
        assert.ok(parsed.startsWith('__invalid_clock__:'));
        assert.equal(formatClockDisplay(parsed, format), input);
    }
    assert.equal(parseClockDisplay('', '12h', false), null);
});
