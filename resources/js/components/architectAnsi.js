/**
 * ANSI escape sequences to lines of styled text, for streamed terminal output.
 *
 * The JavaScript twin of Support\Highlight\Ansi (PHP): the same rules, checked against the same cases in
 * tests/fixtures/ansi-cases.json. Colours and styles (SGR) become classes (`arch-ansi-fg-N`, `arch-ansi-bold` …) or, outside the
 * 16 themed colours, a validated `#rrggbb` inline style; a carriage return or backspace moves the cursor so later text overwrites
 * earlier text; "erase in line" is honoured; every other escape sequence and control character is dropped. Nothing here produces
 * markup: callers set text with textContent.
 *
 * Unlike the PHP parser this one is incremental: write() may be given output in arbitrary pieces, and an escape sequence split
 * between two pieces is completed by the next one.
 */

const LEVELS = [0, 95, 135, 175, 215, 255];
// An escape sequence that has not finished after this many characters is garbage, not a sequence still arriving.
const MAX_PENDING = 4096;

const resetStyle = () => ({ fg: null, bg: null, bold: false, dim: false, italic: false, underline: false, strike: false });
const hex = (r, g, b) => `#${[r, g, b].map((n) => n.toString(16).padStart(2, '0')).join('')}`;

function palette(n) {
    if (!Number.isInteger(n) || n < 0 || n > 255) return null;
    if (n < 16) return String(n);
    if (n < 232) {
        const m = n - 16;

        return hex(LEVELS[Math.floor(m / 36)], LEVELS[Math.floor((m % 36) / 6)], LEVELS[m % 6]);
    }
    const level = 8 + 10 * (n - 232);

    return hex(level, level, level);
}

function styleKey(style) {
    const classes = [];
    const inline = [];
    for (const [name, property] of [['fg', 'color'], ['bg', 'background-color']]) {
        const value = style[name];
        if (value === null) continue;
        if (value[0] === '#') inline.push(`${property}:${value}`);
        else classes.push(`arch-ansi-${name}-${value}`);
    }
    for (const flag of ['bold', 'dim', 'italic', 'underline', 'strike']) {
        if (style[flag]) classes.push(`arch-ansi-${flag}`);
    }

    return `${classes.join(' ')}\u001f${inline.join(';')}`;
}

function applySgr(style, params) {
    const codes = params === '' ? [0] : params.split(/[;:]/).map((p) => (p === '' ? 0 : parseInt(p, 10)));
    let next = { ...style };

    for (let i = 0; i < codes.length; i++) {
        const code = codes[i];
        if (code === 0) next = resetStyle();
        else if (code === 1) next.bold = true;
        else if (code === 2) next.dim = true;
        else if (code === 3) next.italic = true;
        else if (code === 4) next.underline = true;
        else if (code === 9) next.strike = true;
        else if (code === 22) { next.bold = false; next.dim = false; }
        else if (code === 23) next.italic = false;
        else if (code === 24) next.underline = false;
        else if (code === 29) next.strike = false;
        else if (code >= 30 && code <= 37) next.fg = String(code - 30);
        else if (code >= 90 && code <= 97) next.fg = String(code - 90 + 8);
        else if (code === 39) next.fg = null;
        else if (code >= 40 && code <= 47) next.bg = String(code - 40);
        else if (code >= 100 && code <= 107) next.bg = String(code - 100 + 8);
        else if (code === 49) next.bg = null;
        else if (code === 38 || code === 48) {
            const target = code === 38 ? 'fg' : 'bg';
            const mode = codes[i + 1];
            let color;
            if (mode === 5 && codes[i + 2] !== undefined) {
                color = palette(codes[i + 2]);
                i += 2;
            } else if (mode === 2 && codes[i + 4] !== undefined) {
                const channels = codes.slice(i + 2, i + 5);
                color = channels.every((c) => c >= 0 && c <= 255) ? hex(...channels) : null;
                i += 4;
            } else break;
            if (color !== null && color !== undefined) next[target] = color;
        }
    }

    return next;
}

const isControl = (ch) => /^[\u0000-\u001f\u007f\u0080-\u009f]$/.test(ch);

/** A line's characters as segments: `[{ text, class, style }]`. */
export function architectAnsiSegments(line) {
    const segments = [];
    let last = null;
    line.chars.forEach((char, index) => {
        const key = line.styles[index];
        if (key === last) {
            segments[segments.length - 1].text += char;
            return;
        }
        const [classes, inline] = key.split('\u001f');
        segments.push({ text: char, class: classes === '' ? null : classes, style: inline === '' ? null : inline });
        last = key;
    });

    return segments;
}

/**
 * The state of one terminal output. `write(text)` adds output; `lines` are `{ chars, styles }`. `write` returns
 * `{ from, removed }`: the index of the first line that changed (counted after removals) and how many old lines were dropped from
 * the start to respect `maxLines`, so a view can update only what changed.
 */
export function architectAnsiState({ maxLines = Infinity } = {}) {
    const state = {
        lines: [{ chars: [], styles: [] }],
        cursor: 0,
        style: resetStyle(),
        key: styleKey(resetStyle()),
        pending: '',

        write(text) {
            const chars = Array.from(this.pending + text);
            this.pending = '';
            const n = chars.length;
            let row = this.lines.length - 1;
            let from = row;
            const touch = () => { from = Math.min(from, row); };

            for (let i = 0; i < n; i++) {
                const char = chars[i];

                if (char === '\u001b') {
                    const nextChar = chars[i + 1];
                    if (nextChar === undefined) { this.pending = char; break; }
                    if (nextChar === '[') {
                        let j = i + 2;
                        let params = '';
                        while (j < n && /^[\u0030-\u003f\u0020-\u002f]$/.test(chars[j])) params += chars[j++];
                        if (j >= n) { this.pending = chars.slice(i).join(''); break; }
                        const final = chars[j];
                        if (final === 'm') {
                            this.style = applySgr(this.style, params);
                            this.key = styleKey(this.style);
                        } else if (final === 'K') {
                            const mode = params === '' ? 0 : parseInt(params, 10);
                            const line = this.lines[row];
                            if (mode === 0) { line.chars.length = Math.min(line.chars.length, this.cursor); line.styles.length = line.chars.length; touch(); }
                            else if (mode === 2) { line.chars = []; line.styles = []; touch(); }
                            else if (mode === 1) { for (let k = 0; k < Math.min(this.cursor, line.chars.length); k++) line.chars[k] = ' '; touch(); }
                        }
                        i = j;
                    } else if (nextChar === ']') {
                        let j = i + 2;
                        while (j < n && chars[j] !== '\u0007' && !(chars[j] === '\u001b' && chars[j + 1] === '\\')) j++;
                        if (j >= n) {
                            if (n - i > MAX_PENDING) { i += 1; continue; }
                            this.pending = chars.slice(i).join('');
                            break;
                        }
                        i = chars[j] === '\u001b' ? j + 1 : j;
                    } else if (['(', ')', '*', '+'].includes(nextChar)) {
                        if (i + 2 >= n) { this.pending = chars.slice(i).join(''); break; }
                        i += 2;
                    } else i += 1;
                    continue;
                }

                if (char === '\n') {
                    this.lines.push({ chars: [], styles: [] });
                    row++;
                    this.cursor = 0;
                } else if (char === '\r') this.cursor = 0;
                else if (char === '\b') this.cursor = Math.max(0, this.cursor - 1);
                else if (char === '\t' || !isControl(char)) {
                    const line = this.lines[row];
                    // After "erase line" the cursor can be past the text: the gap is blank.
                    while (line.chars.length < this.cursor) { line.chars.push(' '); line.styles.push(this.key); }
                    line.chars[this.cursor] = char;
                    line.styles[this.cursor] = this.key;
                    this.cursor++;
                    touch();
                }
            }

            if (this.pending.length > MAX_PENDING) this.pending = '';
            let removed = 0;
            if (this.lines.length > maxLines) {
                removed = this.lines.length - maxLines;
                this.lines.splice(0, removed);
                from = Math.max(0, from - removed);
            }

            return { from, removed };
        },

        // Output has ended: an unfinished escape sequence at the very end is dropped.
        finish() {
            this.pending = '';
        },
    };

    return state;
}

/** Output as lines of segments, with the same trailing-blank-line rule as the PHP parser. */
export function architectAnsiParse(text) {
    const state = architectAnsiState();
    state.write(text);
    state.finish();
    const lines = state.lines.slice();
    while (lines.length > 1 && lines[lines.length - 1].chars.length === 0) lines.pop();

    return lines.map(architectAnsiSegments);
}
