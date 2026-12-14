import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectSseParser, architectStreamEvent, architectStreamRequest, architectStreamUrlAllowed } from '../../resources/js/components/architectStream.js';

const parse = (...pieces) => {
    const events = [];
    const parser = architectSseParser((event) => events.push(event));
    pieces.forEach((piece) => parser.feed(piece));
    parser.end();

    return events;
};

test('events are parsed however the text is split', () => {
    const whole = 'event: chunk\ndata: {"text":"a"}\n\nevent: done\ndata: {}\n\n';
    const expected = parse(whole);
    assert.equal(expected.length, 2);
    for (let cut = 1; cut < whole.length; cut++) assert.deepEqual(parse(whole.slice(0, cut), whole.slice(cut)), expected, `cut at ${cut}`);
});

test('line endings, comments, multi-line data, ids and the BOM are handled', () => {
    assert.deepEqual(parse('\uFEFF: ping\r\nid: 7\r\nevent: x\r\ndata: a\r\ndata: b\r\n\r\n'), [{ event: 'x', data: 'a\nb', id: '7' }]);
    assert.deepEqual(parse('data: a\r', '\n\r', '\n'), [{ event: 'message', data: 'a', id: null }]);
});

test('an event cut off by the end of the stream is discarded', () => {
    assert.deepEqual(parse('data: never finished'), []);
});

test('events map to the protocol, and unknown ones are ignored', () => {
    assert.deepEqual(architectStreamEvent({ event: 'chunk', data: '{"text":"hi"}' }), { type: 'chunk', text: 'hi' });
    assert.deepEqual(architectStreamEvent({ event: 'chunk', data: '"hi"' }), { type: 'chunk', text: 'hi' });
    assert.deepEqual(architectStreamEvent({ event: 'message', data: 'plain text' }), { type: 'chunk', text: 'plain text' });
    assert.deepEqual(architectStreamEvent({ event: 'status', data: '{"status":"running"}' }), { type: 'status', status: 'running', exitCode: null });
    assert.equal(architectStreamEvent({ event: 'status', data: '{"status":"exploding"}' }), null);
    assert.deepEqual(architectStreamEvent({ event: 'done', data: '{"status":"error","exitCode":2}' }), { type: 'done', status: 'error', exitCode: 2 });
    assert.deepEqual(architectStreamEvent({ event: 'error', data: '{"message":"nope"}' }), { type: 'error', message: 'nope' });
    assert.equal(architectStreamEvent({ event: 'whatever', data: '{}' }), null);
});

test('only relative and http(s) stream addresses are allowed', () => {
    assert.equal(architectStreamUrlAllowed('/stream'), true);
    assert.equal(architectStreamUrlAllowed('https://example.com/s'), true);
    for (const bad of ['javascript:alert(1)', 'data:text/plain,x', 'mailto:a@b.c', '', '/a b']) assert.equal(architectStreamUrlAllowed(bad), false, bad);
});

const response = (body, { ok = true, type = 'text/event-stream; charset=utf-8', status = 200 } = {}) => ({
    ok,
    status,
    headers: { get: () => type },
    body: { getReader: () => { const chunks = [...body]; return { read: async () => (chunks.length ? { done: false, value: new TextEncoder().encode(chunks.shift()) } : { done: true }) }; } },
});

test('a stream is read to its end, with multi-byte text split across chunks', async () => {
    const bytes = new TextEncoder().encode('event: chunk\ndata: {"text":"日本"}\n\n');
    const events = [];
    const fetcher = async () => ({
        ok: true,
        headers: { get: () => 'text/event-stream' },
        body: { getReader: () => { const parts = [bytes.slice(0, 22), bytes.slice(22)]; return { read: async () => (parts.length ? { done: false, value: parts.shift() } : { done: true }) }; } },
    });
    await architectStreamRequest({ url: '/s', fetcher, onEvent: (e) => events.push(e) });
    assert.deepEqual(events, [{ type: 'chunk', text: '日本' }]);
});

test('an HTTP error, a wrong content type and a refused address reject; an abort does not', async () => {
    await assert.rejects(architectStreamRequest({ url: '/s', fetcher: async () => response([], { ok: false, status: 403 }), onEvent() {} }), (error) => error.status === 403);
    await assert.rejects(architectStreamRequest({ url: '/s', fetcher: async () => response([], { type: 'text/html' }), onEvent() {} }), /not an event stream/);
    await assert.rejects(architectStreamRequest({ url: 'javascript:alert(1)', onEvent() {} }), /not allowed/);
    await architectStreamRequest({ url: '/s', fetcher: async () => { throw Object.assign(new Error('aborted'), { name: 'AbortError' }); }, onEvent() {} });
});
