/**
 * Streaming transport for terminals and messages: Server-Sent Events read with fetch.
 *
 * Why not EventSource: it reconnects by itself when the connection drops, which would run a command or a model request again.
 * Here the stream is read once; a dropped connection is an error the reader sees, and nothing restarts without them.
 *
 * Protocol (what Entelechy\Architect\Support\Stream\StreamResponse sends, and what any server can send):
 *   event: chunk    data: {"text": "…"}                      output to append
 *   event: status   data: {"status": "running|done|error"}   state change; "done"/"error" may carry "exitCode"
 *   event: done     data: {"exitCode": 0}                    the end, success unless "status": "error"
 *   event: error    data: {"message": "…"}                   the end, failed
 * `chunk` data that is not JSON is taken as the text itself, so a plain SSE source also works. Unknown events are ignored. The
 * endpoint must authorise the request: nothing in the browser is a permission check.
 */

const MAX_BUFFER = 1024 * 1024;

/**
 * An incremental parser for the SSE wire format. `feed(text)` takes text as it arrives (any split) and calls `onEvent` with
 * `{ event, data, id }` for each complete event; an event cut off by the end of the stream is discarded, as the format requires.
 */
export function architectSseParser(onEvent) {
    let buffer = '';
    let started = false;
    let afterCR = false;
    let data = [];
    let event = '';
    let id = null;

    const dispatch = () => {
        if (data.length > 0) onEvent({ event: event === '' ? 'message' : event, data: data.join('\n'), id });
        data = [];
        event = '';
    };

    const line = (text) => {
        if (text === '') return dispatch();
        if (text[0] === ':') return;
        const colon = text.indexOf(':');
        const name = colon === -1 ? text : text.slice(0, colon);
        let value = colon === -1 ? '' : text.slice(colon + 1);
        if (value[0] === ' ') value = value.slice(1);
        if (name === 'event') event = value;
        else if (name === 'data') data.push(value);
        else if (name === 'id' && !value.includes('\u0000')) id = value;
    };

    return {
        feed(chunk) {
            if (!started) {
                chunk = chunk.replace(/^\uFEFF/, '');
                started = true;
            }
            // A \r at the end of one piece may be the first half of \r\n.
            if (afterCR && chunk[0] === '\n') chunk = chunk.slice(1);
            afterCR = false;
            buffer += chunk;
            const breaks = /\r\n|\n|\r/g;
            let last = 0;
            let match;
            while ((match = breaks.exec(buffer)) !== null) {
                if (match[0] === '\r' && match.index + 1 === buffer.length) afterCR = true;
                line(buffer.slice(last, match.index));
                last = match.index + match[0].length;
            }
            buffer = buffer.slice(last);
            if (buffer.length > MAX_BUFFER) throw new Error('stream line too long');
        },

        end() {
            buffer = '';
            data = [];
            event = '';
        },
    };
}

/**
 * Turns an SSE event into `{ type: 'chunk', text }`, `{ type: 'status', status, exitCode }`, `{ type: 'done', status, exitCode }`
 * or `{ type: 'error', message }`; null for events this protocol does not use.
 */
export function architectStreamEvent({ event, data }) {
    const json = () => {
        try {
            return JSON.parse(data);
        } catch {
            return undefined;
        }
    };
    const exit = (value) => (Number.isInteger(value) ? value : null);

    if (event === 'chunk' || event === 'message') {
        const parsed = json();
        if (typeof parsed === 'string') return { type: 'chunk', text: parsed };
        if (parsed && typeof parsed === 'object' && typeof parsed.text === 'string') return { type: 'chunk', text: parsed.text };

        return { type: 'chunk', text: data };
    }
    if (event === 'status') {
        const parsed = json();
        const status = parsed?.status;
        if (!['running', 'done', 'error'].includes(status)) return null;

        return { type: 'status', status, exitCode: exit(parsed.exitCode) };
    }
    if (event === 'done') {
        const parsed = json();

        return { type: 'done', status: parsed?.status === 'error' ? 'error' : 'done', exitCode: exit(parsed?.exitCode) };
    }
    if (event === 'error') {
        const parsed = json();

        return { type: 'error', message: typeof parsed?.message === 'string' ? parsed.message.slice(0, 300) : '' };
    }

    return null;
}

/** Only a relative or http(s) address is read as a stream. */
export function architectStreamUrlAllowed(url) {
    return typeof url === 'string' && url !== '' && !/[\u0000-\u0020\u007f]/.test(url) && (!/^[a-z][a-z0-9+.-]*:/i.test(url) || /^https?:/i.test(url));
}

/**
 * Reads one stream. Resolves when the server ends it; rejects with an Error (`status` set for an HTTP error) when the request
 * fails, the response is not an event stream, or the stream breaks. An aborted request resolves quietly.
 */
export async function architectStreamRequest({ url, signal, onEvent, fetcher = null }) {
    if (!architectStreamUrlAllowed(url)) throw new Error('stream address not allowed');
    const send = fetcher ?? ((address, init) => fetch(address, init));
    let response;
    try {
        response = await send(url, { credentials: 'same-origin', headers: { Accept: 'text/event-stream', 'X-Requested-With': 'XMLHttpRequest' }, signal });
    } catch (error) {
        if (error?.name === 'AbortError') return;
        throw error;
    }
    if (!response.ok) throw Object.assign(new Error(`HTTP ${response.status}`), { status: response.status });
    if (!(response.headers?.get?.('content-type') ?? '').includes('text/event-stream')) throw new Error('not an event stream');

    const parser = architectSseParser((raw) => {
        const event = architectStreamEvent(raw);
        if (event !== null) onEvent(event);
    });
    const decoder = new TextDecoder('utf-8');
    const reader = response.body.getReader();
    try {
        for (;;) {
            const { value, done } = await reader.read();
            if (done) break;
            parser.feed(decoder.decode(value, { stream: true }));
        }
        parser.feed(decoder.decode());
        parser.end();
    } catch (error) {
        if (error?.name === 'AbortError') return;
        throw error;
    }
}
