/**
 * Backs MentionTextField. The textarea shows readable text ("@Ada Lovelace"); the stored value encodes each
 * mention as `{trigger}[{label}]({key})`. Plain text escapes backslashes as `\\` and a literal `{trigger}[` as
 * `\{trigger}[`, so typed text can never become a mention when the value is read back.
 */
import { createRequestGate, fetchSuggestions, filterSuggestions, normalizeSuggestions } from './architectSuggestText.js';

const KEY = /^[A-Za-z0-9_.:-]{1,100}$/;

export function parseMentionValue(value, triggers) {
    const source = typeof value === 'string' ? value : '';
    let text = '';
    const mentions = [];
    let index = 0;

    while (index < source.length) {
        const char = source[index];
        if (char === '\\' && index + 1 < source.length) {
            const next = source[index + 1];
            if (next === '\\' || (triggers.includes(next) && source[index + 2] === '[')) {
                text += next;
                index += 2;
                continue;
            }
        }
        if (triggers.includes(char) && source[index + 1] === '[') {
            const match = /^\[([^\]\n\r]{1,100})\]\(([A-Za-z0-9_.:-]{1,100})\)/.exec(source.slice(index + 1));
            if (match) {
                const display = char + match[1];
                mentions.push({ trigger: char, label: match[1], key: match[2], start: text.length, end: text.length + display.length });
                text += display;
                index += 1 + match[0].length;
                continue;
            }
        }
        text += char;
        index += 1;
    }

    return { text, mentions };
}

function escapePlain(text, triggers) {
    let result = '';
    for (let index = 0; index < text.length; index += 1) {
        const char = text[index];
        if (char === '\\') result += '\\\\';
        else if (triggers.includes(char) && text[index + 1] === '[') result += `\\${char}`;
        else result += char;
    }

    return result;
}

export function serializeMentionValue(text, mentions, triggers) {
    let result = '';
    let cursor = 0;
    [...mentions].sort((a, b) => a.start - b.start).forEach((mention) => {
        result += escapePlain(text.slice(cursor, mention.start), triggers);
        result += `${mention.trigger}[${mention.label}](${mention.key})`;
        cursor = mention.end;
    });

    return result + escapePlain(text.slice(cursor), triggers);
}

/** The replaced range in the old text, using the caret to disambiguate repeated characters. */
export function editRange(oldText, newText, caretAfter = null, selectionBefore = null) {
    const delta = newText.length - oldText.length;
    let prefix = 0;
    while (prefix < oldText.length && prefix < newText.length && oldText[prefix] === newText[prefix]) prefix += 1;

    if (Number.isInteger(caretAfter)) {
        const oldEnd = Math.min(oldText.length, Math.max(0, caretAfter - delta));
        const start = Math.max(0, Math.min(prefix, caretAfter, oldEnd, selectionBefore ?? Infinity));

        return { start, oldEnd: Math.max(start, oldEnd), delta };
    }

    let oldEnd = oldText.length;
    let newEnd = newText.length;
    while (oldEnd > prefix && newEnd > prefix && oldText[oldEnd - 1] === newText[newEnd - 1]) {
        oldEnd -= 1;
        newEnd -= 1;
    }

    return { start: prefix, oldEnd, delta };
}

/** Mentions touched by an edit become plain text; later mentions move with the text. */
export function updateMentions(mentions, { start, oldEnd, delta }) {
    return mentions.flatMap((mention) => {
        if (mention.end <= start) return [mention];
        if (mention.start >= oldEnd) return [{ ...mention, start: mention.start + delta, end: mention.end + delta }];

        return [];
    });
}

/** The trigger query ending at the caret, such as "@ad" in "Hello @ad", if the caret is in one. */
export function findMentionQuery(text, caret, triggers, mentions = [], maxLength = 50) {
    for (let index = caret - 1; index >= 0 && caret - index <= maxLength + 1; index -= 1) {
        const char = text[index];
        if (/\s/.test(char)) return null;
        if (triggers.includes(char)) {
            const before = index === 0 ? '' : text[index - 1];
            if (before !== '' && !/[\s([{"'“‘]/.test(before)) return null;
            if (mentions.some((mention) => index >= mention.start && index < mention.end)) return null;

            return { trigger: char, start: index, term: text.slice(index + 1, caret) };
        }
    }

    return null;
}

export function architectMentionText({ value, triggers = {}, minChars = 0, limit = 8, debounce = 200, labels = {} }) {
    const symbols = Object.keys(triggers);
    const local = Object.fromEntries(symbols.map((symbol) => [symbol, normalizeSuggestions(triggers[symbol].options ?? [])]));
    const initial = parseMentionValue(value, symbols);

    return {
        value,
        text: initial.text,
        mentions: initial.mentions,
        query: null,
        items: [],
        activeIndex: -1,
        state: 'idle',
        selectionBefore: null,
        announcement: '',
        timer: null,
        gate: createRequestGate(),

        init() {
            this.$watch('value', (next) => {
                if (next === this.serialized()) return;
                const parsed = parseMentionValue(next, symbols);
                this.text = parsed.text;
                this.mentions = parsed.mentions;
            });
        },

        get open() {
            return this.query !== null && this.state !== 'idle';
        },

        get message() {
            if (this.state === 'loading') return labels.loading ?? '';
            if (this.state === 'error') return labels.error ?? '';
            if (this.state === 'empty') return labels.empty ?? '';
            if (this.state === 'ready') return (labels.count ?? '').replace(':count', String(this.items.length));

            return '';
        },

        serialized() {
            return this.text === '' ? null : serializeMentionValue(this.text, this.mentions, symbols);
        },

        commit() {
            this.value = this.serialized();
        },

        beforeInput(element) {
            this.selectionBefore = element.selectionStart;
        },

        onInput(element) {
            const next = element.value;
            this.mentions = updateMentions(this.mentions, editRange(this.text, next, element.selectionStart, this.selectionBefore));
            this.text = next;
            this.selectionBefore = null;
            this.commit();
            this.detect(element.selectionStart ?? next.length);
        },

        detect(caret) {
            this.query = findMentionQuery(this.text, caret, symbols, this.mentions);
            this.activeIndex = -1;
            clearTimeout(this.timer);
            if (this.query === null || this.query.term.length < minChars) {
                this.close(false);

                return;
            }
            const config = triggers[this.query.trigger];
            if (!config.source) {
                this.show(this.query.term === '' ? local[this.query.trigger].slice(0, limit) : filterSuggestions(local[this.query.trigger], this.query.term, limit));

                return;
            }
            const { trigger, term } = this.query;
            this.timer = setTimeout(() => this.load(config.source, trigger, term), debounce);
        },

        async load(source, trigger, term) {
            const request = this.gate.next();
            this.state = 'loading';
            try {
                const results = await fetchSuggestions(source, { q: term, trigger }, request.signal);
                if (this.gate.isCurrent(request.id)) this.show(results.filter((item) => KEY.test(item.value)).slice(0, limit));
            } catch (error) {
                if (this.gate.isCurrent(request.id) && error?.name !== 'AbortError') {
                    this.items = [];
                    this.state = 'error';
                }
            }
        },

        show(items) {
            this.items = items.filter((item) => KEY.test(item.value) && !/[\]\n\r]/.test(item.label));
            this.state = this.items.length === 0 ? 'empty' : 'ready';
        },

        move(delta) {
            if (this.items.length === 0) return;
            this.activeIndex = this.activeIndex < 0
                ? (delta < 0 ? this.items.length - 1 : 0)
                : (this.activeIndex + delta + this.items.length) % this.items.length;
        },

        choose(item, element = this.$refs?.input) {
            if (this.query === null) return;
            const caret = this.query.start + 1 + this.query.term.length;
            const display = this.query.trigger + item.label;
            const inserted = `${display} `;
            const range = { start: this.query.start, oldEnd: caret, delta: inserted.length - (caret - this.query.start) };
            this.mentions = [
                ...updateMentions(this.mentions, range),
                { trigger: this.query.trigger, label: item.label, key: item.value, start: this.query.start, end: this.query.start + display.length },
            ].sort((a, b) => a.start - b.start);
            this.text = this.text.slice(0, this.query.start) + inserted + this.text.slice(caret);
            const position = this.query.start + inserted.length;
            this.commit();
            this.close();
            if (element) {
                element.value = this.text;
                element.setSelectionRange?.(position, position);
                element.focus?.();
            }
        },

        onKeydown(event) {
            const element = event.target;
            if (this.open) {
                if (event.key === 'ArrowDown') { event.preventDefault(); this.move(1); return; }
                if (event.key === 'ArrowUp') { event.preventDefault(); this.move(-1); return; }
                if ((event.key === 'Enter' || event.key === 'Tab') && this.activeIndex >= 0) {
                    event.preventDefault();
                    this.choose(this.items[this.activeIndex], element);
                    return;
                }
                if (event.key === 'Escape') { event.preventDefault(); this.close(); return; }
            }
            if (event.key === 'Backspace' && element.selectionStart === element.selectionEnd) {
                const mention = this.mentions.find((candidate) => candidate.end === element.selectionStart);
                if (mention) {
                    event.preventDefault();
                    this.text = this.text.slice(0, mention.start) + this.text.slice(mention.end);
                    this.mentions = updateMentions(this.mentions, { start: mention.start, oldEnd: mention.end, delta: mention.start - mention.end });
                    element.value = this.text;
                    element.setSelectionRange?.(mention.start, mention.start);
                    this.commit();
                    this.announcement = (labels.removed ?? '').replace(':label', mention.trigger + mention.label);
                }
            }
        },

        close(cancel = true) {
            clearTimeout(this.timer);
            if (cancel) this.gate.cancel();
            this.query = cancel ? null : this.query;
            this.items = [];
            this.activeIndex = -1;
            this.state = 'idle';
        },

    };
}

export function registerArchitectMentionText(Alpine) {
    Alpine.data('architectMentionText', architectMentionText);
}
