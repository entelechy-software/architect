import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/views/stats/partials/date-filter.blade.php', import.meta.url), 'utf8');
const callback = source.match(/onChange: (\(selectedDates\) => \{[\s\S]*?\n\s+\}),/)?.[1];
assert.ok(callback, 'Dashboard date filter callback was not found');
const flatpickr = createRequire(import.meta.url)('flatpickr');

test('dashboard selects calendar dates without shifting them to UTC', () => {
    const previousTimezone = process.env.TZ;
    process.env.TZ = 'Pacific/Auckland';
    try {
        const writes = [];
        const handler = new Function('flatpickr', '$wire', `return ${callback}`)(
            flatpickr, { set: (...args) => writes.push(args) },
        );
        const first = new Date(2026, 0, 2);
        const last = new Date(2026, 0, 4);
        assert.equal(first.toISOString().slice(0, 10), '2026-01-01');
        handler([first]);
        assert.deepEqual(writes, []);
        handler([first, last]);
        assert.deepEqual(writes, [['dateFrom', '2026-01-02'], ['dateTo', '2026-01-04']]);
    } finally {
        if (previousTimezone === undefined) delete process.env.TZ;
        else process.env.TZ = previousTimezone;
    }
});
