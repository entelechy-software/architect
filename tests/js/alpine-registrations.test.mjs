import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

// Alpine.data() silently replaces an earlier registration of the same name, which breaks whichever component loaded first.
test('every Alpine.data name is registered once', () => {
    const dir = new URL('../../resources/js/', import.meta.url);
    const files = [];
    const walk = (url) => {
        for (const entry of readdirSync(url, { withFileTypes: true })) {
            const child = new URL(entry.name + (entry.isDirectory() ? '/' : ''), url);
            if (entry.isDirectory()) walk(child);
            else if (entry.name.endsWith('.js')) files.push(child);
        }
    };
    walk(dir);

    const seen = new Map();
    for (const file of files) {
        // Comments may mention a registration; only real calls count.
        const source = readFileSync(file, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
        for (const [, name] of source.matchAll(/Alpine\.data\(\s*['"]([A-Za-z0-9_]+)['"]/g)) {
            seen.set(name, [...(seen.get(name) ?? []), file.pathname.split('/resources/js/')[1]]);
        }
    }

    const duplicates = [...seen].filter(([, where]) => where.length > 1).map(([name, where]) => `${name}: ${where.join(', ')}`);
    assert.deepEqual(duplicates, []);
    assert.ok(seen.size > 50, 'the scan found the registrations');
});
