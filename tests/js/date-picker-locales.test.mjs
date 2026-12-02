import { createRequire } from 'node:module';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const require = createRequire(import.meta.url);
const locales = require('flatpickr/dist/l10n/index.js').default;
const php = await readFile(new URL('../../src/Support/DatePickerLocale.php', import.meta.url), 'utf8');
const list = php.match(/SUPPORTED = \[([\s\S]*?)\];/)?.[1];
assert.ok(list);
const identifiers = [...list.matchAll(/'([^']+)'/g)].map(match => match[1]);

test('configured picker identifiers match the bundled flatpickr locales', () => {
    assert.deepEqual([...identifiers].sort(), Object.keys(locales).sort());
});
