import { architectAnsiSegments, architectAnsiState } from './architectAnsi.js';
import { architectStreamRequest, architectStreamUrlAllowed } from './architectStream.js';

/**
 * Streaming for <x-architect::terminal stream-url="…"> and <x-architect::message stream-url="…">.
 *
 * The terminal reads Server-Sent Events (see architectStream.js), interprets ANSI colour in each chunk, keeps at most `maxLines`
 * lines (older lines are dropped and the reader is told), and follows the output only while the reader is at the bottom of it.
 * Output goes into the DOM as text and generated classes, never as markup. Screen readers hear the state changes (running,
 * finished, failed, stopped) but not every line: the output region is not a live region.
 */

const FRAME = typeof requestAnimationFrame === 'function' ? requestAnimationFrame : (callback) => setTimeout(callback, 16);

function fillLine(element, line) {
    element.replaceChildren();
    for (const segment of architectAnsiSegments(line)) {
        if (segment.class === null && segment.style === null) {
            element.append(document.createTextNode(segment.text));
            continue;
        }
        const span = document.createElement('span');
        if (segment.class !== null) span.className = segment.class;
        if (segment.style !== null) span.setAttribute('style', segment.style);
        span.textContent = segment.text;
        element.append(span);
    }
}

export function architectTerminal({ url = null, autostart = true, maxLines = 2000, status = 'done', exitCode = null, labels = {} } = {}) {
    let root = null;
    let code = null;
    let scroller = null;
    let output = architectAnsiState({ maxLines });
    let controller = null;
    let queued = null;
    let framed = false;
    let session = 0;

    return {
        status: url !== null && !autostart ? 'idle' : status,
        exitCode,
        truncated: false,
        detail: '',

        init() {
            root = this.$root;
            code = root.querySelector('.arch-code-block__code');
            scroller = root.querySelector('.arch-code-block__scroller');
            if (url !== null && autostart && architectStreamUrlAllowed(url)) this.start();
            else if (url !== null && !architectStreamUrlAllowed(url)) this.fail();
        },

        // A terminal that does not start by itself can be started again by the reader; one that does cannot, so a run is never repeated by accident.
        get canStart() {
            return url !== null && !autostart && this.status !== 'running';
        },

        get statusText() {
            if (this.status === 'running') return labels.running ?? '';
            if (this.status === 'stopped') return labels.stopped ?? '';
            if (this.status === 'error') return (labels.failed ?? '') + (this.exitCode !== null ? ` (${this.exitCode})` : '') + (this.detail !== '' ? `: ${this.detail}` : '');
            if (this.status === 'idle') return '';

            return labels.finished ?? '';
        },

        // The first line is kept as a single empty element so that an empty output still has a line to number and copy.
        reset() {
            output = architectAnsiState({ maxLines });
            code.replaceChildren(Object.assign(document.createElement('span'), { className: 'arch-code-block__line' }));
            this.truncated = false;
            this.exitCode = null;
            this.detail = '';
        },

        async start() {
            if (this.status === 'running') return;
            controller?.abort();
            const mine = ++session;
            controller = new AbortController();
            this.reset();
            this.status = 'running';
            try {
                await architectStreamRequest({ url, signal: controller.signal, onEvent: (event) => mine === session && this.handle(event) });
                // The server closed the stream without saying how it went: that is not a success.
                if (mine === session && this.status === 'running') this.finish('error', null, labels.interrupted ?? '');
            } catch (error) {
                if (mine === session) this.finish('error', null, error?.status ? `HTTP ${error.status}` : (labels.unreachable ?? ''));
            }
        },

        stop() {
            if (this.status !== 'running') return;
            session++;
            controller?.abort();
            this.flush();
            this.finish('stopped', null, '');
        },

        handle(event) {
            if (event.type === 'chunk') this.append(event.text);
            else if (event.type === 'status' && event.status === 'running') this.status = 'running';
            else if (event.type === 'status' || event.type === 'done') this.finish(event.status, event.exitCode, '');
            else if (event.type === 'error') this.finish('error', null, event.message);
        },

        append(text) {
            const result = output.write(text);
            if (result.removed > 0) this.truncated = true;
            queued = queued === null ? { from: result.from, removed: result.removed } : { from: Math.max(0, Math.min(queued.from - result.removed, result.from)), removed: queued.removed + result.removed };
            if (!framed) {
                framed = true;
                FRAME(() => {
                    framed = false;
                    this.flush();
                });
            }
        },

        // Updates only the lines that changed, and keeps following the output if the reader was at its end.
        flush() {
            if (queued === null) return;
            const { from, removed } = queued;
            queued = null;
            const follow = scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 8;
            for (let i = 0; i < removed && code.firstChild; i++) code.firstChild.remove();
            const lines = output.lines;
            while (code.children.length < lines.length) code.append(Object.assign(document.createElement('span'), { className: 'arch-code-block__line' }));
            for (let i = Math.min(from, lines.length - 1); i < lines.length; i++) fillLine(code.children[i], lines[i]);
            if (follow) scroller.scrollTop = scroller.scrollHeight;
        },

        finish(status, exit, detail) {
            this.flush();
            output.finish();
            this.status = status;
            this.exitCode = exit;
            this.detail = detail;
            controller = null;
            this.$dispatch('architect:terminal:finish', { status, exitCode: exit });
        },

        fail() {
            this.status = 'error';
            this.detail = labels.unreachable ?? '';
        },

        destroy() {
            session++;
            controller?.abort();
        },
    };
}

export function architectMessageStream({ url, labels = {} } = {}) {
    let controller = null;
    let session = 0;
    let target = null;

    return {
        status: 'idle',
        detail: '',

        init() {
            target = this.$refs.stream;
            if (architectStreamUrlAllowed(url)) this.start();
            else this.finish('error', labels.unreachable ?? '');
        },

        get announcement() {
            if (this.status === 'done') return labels.finished ?? '';
            if (this.status === 'stopped') return labels.stopped ?? '';
            if (this.status === 'error') return (labels.failed ?? '') + (this.detail !== '' ? `: ${this.detail}` : '');

            return '';
        },

        async start() {
            const mine = ++session;
            controller = new AbortController();
            this.status = 'running';
            this.$root.setAttribute('aria-busy', 'true');
            try {
                await architectStreamRequest({
                    url,
                    signal: controller.signal,
                    onEvent: (event) => {
                        if (mine !== session) return;
                        if (event.type === 'chunk') target.append(document.createTextNode(event.text));
                        else if (event.type === 'status' && event.status !== 'running') this.finish(event.status, '');
                        else if (event.type === 'done') this.finish(event.status, '');
                        else if (event.type === 'error') this.finish('error', event.message);
                    },
                });
                if (mine === session && this.status === 'running') this.finish('error', labels.interrupted ?? '');
            } catch (error) {
                if (mine === session) this.finish('error', error?.status ? `HTTP ${error.status}` : (labels.unreachable ?? ''));
            }
        },

        stop() {
            if (this.status !== 'running') return;
            session++;
            controller?.abort();
            this.finish('stopped', '');
        },

        finish(status, detail) {
            this.status = status;
            this.detail = detail;
            controller = null;
            this.$root.removeAttribute('aria-busy');
            this.$root.removeAttribute('data-streaming');
            this.$dispatch('architect:message:finish', { status });
        },

        destroy() {
            session++;
            controller?.abort();
        },
    };
}

export function registerArchitectTerminal(Alpine) {
    Alpine.data('architectTerminal', architectTerminal);
    Alpine.data('architectMessageStream', architectMessageStream);
}
