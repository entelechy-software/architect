import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { architectAnsiParse, architectAnsiSegments, architectAnsiState } from '../../resources/js/components/architectAnsi.js';

const cases = JSON.parse(readFileSync(new URL('../Fixtures/ansi-cases.json', import.meta.url), 'utf8'));

for (const { name, input, lines } of cases) {
    test(`ansi (shared with PHP): ${name}`, () => {
        assert.deepEqual(architectAnsiParse(input), lines);
    });

    test(`ansi streamed one character at a time gives the same result: ${name}`, () => {
        const state = architectAnsiState();
        for (const char of Array.from(input)) state.write(char);
        state.finish();
        const rows = state.lines.slice();
        while (rows.length > 1 && rows[rows.length - 1].chars.length === 0) rows.pop();
        assert.deepEqual(rows.map(architectAnsiSegments), lines);
    });
}

test('an escape sequence split between writes is completed by the next write', () => {
    const state = architectAnsiState();
    state.write('a\u001b[3');
    state.write('1mb');
    assert.deepEqual(architectAnsiSegments(state.lines[0]).map((s) => [s.text, s.class]), [['a', null], ['b', 'arch-ansi-fg-1']]);
});

test('maxLines drops the oldest lines and reports what changed', () => {
    const state = architectAnsiState({ maxLines: 3 });
    const result = state.write('1\n2\n3\n4\n5');
    assert.equal(state.lines.length, 3);
    assert.deepEqual(state.lines.map((l) => l.chars.join('')), ['3', '4', '5']);
    assert.equal(result.removed, 2);
});

test('write reports the first changed line so a view can update only that', () => {
    const state = architectAnsiState();
    state.write('one\ntwo');
    assert.equal(state.write('!').from, 1);
    assert.equal(state.write('\nthree').from, 1);
});
