import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectMentionText, editRange, findMentionQuery, parseMentionValue, serializeMentionValue, updateMentions } from '../../resources/js/components/architectMentionText.js';

const triggers = ['@', '#'];

test('storage round-trips mentions, escaped trigger brackets and backslashes', () => {
    const stored = 'Hi @[Ada Lovelace](user-1), see #[Ops](team.ops)\nLiteral \\@[x](y) and \\\\ path';
    const parsed = parseMentionValue(stored, triggers);
    assert.equal(parsed.text, 'Hi @Ada Lovelace, see #Ops\nLiteral @[x](y) and \\ path');
    assert.deepEqual(parsed.mentions.map(({ trigger, key, start, end }) => [trigger, key, start, end]), [['@', 'user-1', 3, 16], ['#', 'team.ops', 22, 26]]);
    assert.equal(serializeMentionValue(parsed.text, parsed.mentions, triggers), stored);
    assert.deepEqual(parseMentionValue('mail@[a](b) is unknown trigger? no', ['#']).mentions, []);
});

test('edits move later mentions and turn touched mentions into plain text', () => {
    const mentions = [{ trigger: '@', label: 'Ada', key: 'a', start: 1, end: 5 }];
    assert.deepEqual(editRange('x@Ada', 'x@@Ada', 2, 1), { start: 1, oldEnd: 1, delta: 1 });
    assert.equal(updateMentions(mentions, editRange('x@Ada', 'x@@Ada', 2, 1))[0].start, 2);
    assert.equal(updateMentions(mentions, editRange('x@Ada', 'x@Aa', 3, 4)).length, 0);
    assert.equal(updateMentions(mentions, editRange('x@Ada', 'x@Ada!', 6, 5))[0].end, 5);
    assert.deepEqual(editRange('abc', 'abXc'), { start: 2, oldEnd: 2, delta: 1 });
});

test('queries start only at word boundaries and outside existing mentions', () => {
    assert.deepEqual(findMentionQuery('Hello @ad', 9, triggers), { trigger: '@', start: 6, term: 'ad' });
    assert.equal(findMentionQuery('mail@ad', 7, triggers), null);
    assert.equal(findMentionQuery('Hello @ad x', 11, triggers), null);
    assert.deepEqual(findMentionQuery('(#op', 4, triggers), { trigger: '#', start: 1, term: 'op' });
    assert.equal(findMentionQuery('@Ada', 4, triggers, [{ start: 0, end: 4 }]), null);
});

test('choosing a suggestion inserts readable text and stores a stable key', () => {
    const c = architectMentionText({ value: null, debounce: 0, triggers: { '@': { options: [{ value: 'u1', label: 'Ada Lovelace' }, { value: 'u2', label: 'Alan Turing' }, { value: 'bad key', label: 'Bad' }] } } });
    c.$watch = () => {};
    const input = { value: 'Thanks @ad', selectionStart: 10, selectionEnd: 10, setSelectionRange(start) { this.selectionStart = start; this.selectionEnd = start; }, focus() {} };
    c.onInput(input);
    assert.deepEqual(c.items.map((item) => item.value), ['u1']);
    c.onKeydown({ key: 'ArrowDown', target: input, preventDefault() {} });
    c.onKeydown({ key: 'Enter', target: input, preventDefault() {} });
    assert.equal(c.text, 'Thanks @Ada Lovelace ');
    assert.equal(c.value, 'Thanks @[Ada Lovelace](u1) ');
    assert.equal(input.selectionStart, 21);

    input.selectionStart = input.selectionEnd = 20;
    let prevented = false;
    c.onKeydown({ key: 'Backspace', target: input, preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(c.text, 'Thanks  ');
    assert.equal(c.value, 'Thanks  ');
    assert.equal(c.announcement, '');
});

test('remote mention responses ignore stale replies and invalid keys', async () => {
    const previousFetch = globalThis.fetch;
    const previousWindow = globalThis.window;
    globalThis.window = { location: { href: 'https://example.test/' } };
    const pending = [];
    globalThis.fetch = (url, { signal }) => new Promise((resolve) => pending.push({ url: String(url), resolve, signal }));
    try {
        const c = architectMentionText({ value: null, triggers: { '#': { source: '/tags' } } });
        c.query = { trigger: '#', start: 0, term: 'o' };
        const first = c.load('/tags', '#', 'o');
        const second = c.load('/tags', '#', 'op');
        assert.match(pending[1].url, /q=op&trigger=%23/);
        pending[1].resolve({ ok: true, json: async () => [{ value: 'ops', label: 'Ops' }, { value: 'x y', label: 'Bad' }] });
        await second;
        pending[0].resolve({ ok: true, json: async () => [{ value: 'old', label: 'Old' }] });
        await first;
        assert.deepEqual(c.items.map((item) => item.value), ['ops']);
    } finally {
        globalThis.fetch = previousFetch;
        globalThis.window = previousWindow;
    }
});
