import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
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

test('generated locales are current and do not mutate a host picker', async () => {
    execFileSync(process.execPath, [fileURLToPath(new URL('../../scripts/generate-picker-locales.mjs', import.meta.url)), '--check']);
    const french = { custom: true };
    const host = { l10ns: { fr: french } };
    const previousWindow = globalThis.window;
    globalThis.window = { flatpickr: host };
    try {
        const generated = (await import('../../resources/js/generated/flatpickr-locales.mjs')).default;
        assert.deepEqual(Object.keys(generated).sort(), Object.keys(locales).sort());
        for (const name of Object.keys(locales)) {
            assert.equal(JSON.stringify(generated[name]), JSON.stringify(locales[name]), name);
            for (const key of Object.keys(locales[name])) {
                if (typeof locales[name][key] === 'function') {
                    for (const value of [1, 2, 3, 11, 21]) {
                        assert.equal(generated[name][key](value), locales[name][key](value), `${name}.${key}(${value})`);
                    }
                }
            }
        }
        assert.deepEqual(host.l10ns, { fr: french });
        assert.equal(host.l10ns.fr, french);
    } finally {
        if (previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
    }
});
