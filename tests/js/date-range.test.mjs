import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/dateRange.js', import.meta.url), 'utf8');
const { architectDateRange } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

test('pickers restore values, update each endpoint, clear, and clean up', () => {
    let value = { start: '01/01/2026', end: '02/01/2026' };
    const options = [];
    let destroyed = 0;
    globalThis.window = { flatpickr: (_, config) => {
        options.push(config);
        return { destroy: () => destroyed++ };
    } };
    const component = architectDateRange({ wireField: 'formData.dates', minDate: '2026-01-01', maxDate: '2026-12-31' });
    component.$refs = { start: {}, end: {} };
    component.$wire = {
        get: () => value,
        set: (key, next, live) => {
            assert.equal(key, 'formData.dates');
            assert.equal(live, false);
            value = next;
        },
    };
    component.init();
    assert.equal(options[0].defaultDate, '01/01/2026');
    assert.equal(options[1].defaultDate, '02/01/2026');
    assert.equal(options[0].minDate.getFullYear(), 2026);
    assert.equal(options[0].minDate.getMonth(), 0);
    assert.equal(options[0].minDate.getDate(), 1);
    assert.equal(options[1].maxDate.getFullYear(), 2026);
    assert.equal(options[1].maxDate.getMonth(), 11);
    assert.equal(options[1].maxDate.getDate(), 31);
    options[0].onChange([], '03/01/2026');
    assert.deepEqual(value, { start: '03/01/2026', end: '02/01/2026' });
    options[0].onChange([], '');
    options[1].onChange([], '');
    assert.equal(value, null);
    component.destroy();
    assert.equal(destroyed, 2);
    delete globalThis.window;
});

test('datetime pickers use 24-hour time', () => {
    const options = [];
    globalThis.window = { flatpickr: (_, config) => { options.push(config); return { destroy() {} }; } };
    const component = architectDateRange({ wireField: 'formData.times', withTime: true, locale: 'fr' });
    component.$refs = { start: {}, end: {} };
    component.$wire = { get: () => null };
    component.init();
    assert.equal(options[0].enableTime, true);
    assert.equal(options[0].time_24hr, true);
    assert.equal(options[0].dateFormat, 'd/m/Y H:i');
    assert.equal(options[0].locale, 'fr');
    assert.equal(options[1].locale, 'fr');
    delete globalThis.window;
});
