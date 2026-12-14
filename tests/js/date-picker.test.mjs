import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectDatePickerText } from '../../resources/js/components/architectDatePicker.js';

test('the button shows the placeholder, a date, a range, or a count', () => {
    assert.equal(architectDatePickerText(null, 'single', 'en-GB', 'Pick'), 'Pick');
    assert.equal(architectDatePickerText('2026-12-05', 'single', 'en-GB', 'Pick'), '5 Dec 2026');
    assert.equal(architectDatePickerText({ start: '2026-12-05', end: '2026-12-08' }, 'range', 'en-GB', 'Pick'), '5 Dec 2026 – 8 Dec 2026');
    assert.equal(architectDatePickerText({ start: '2026-12-05', end: null }, 'range', 'en-GB', 'Pick'), '5 Dec 2026 –');
    assert.equal(architectDatePickerText({ start: null, end: null }, 'range', 'en-GB', 'Pick'), 'Pick');
    assert.equal(architectDatePickerText(['2026-12-05', '2026-12-06'], 'multiple', 'en-GB', 'Pick'), '5 Dec 2026, 6 Dec 2026');
    assert.equal(architectDatePickerText(['2026-12-05', '2026-12-06', '2026-12-07'], 'multiple', 'en-GB', 'Pick', ':count selected'), '3 selected');
});
