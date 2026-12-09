const INVALID = '__invalid_clock__:';

export function parseClockDisplay(text, format, seconds) {
    const value = text.trim();
    if (!value) return null;

    const match = format === '12h'
        ? value.match(/^(0?[1-9]|1[0-2]):([0-5]\d)(?::([0-5]\d))?\s*(am|pm)$/i)
        : value.match(/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/);
    if (!match || (!seconds && match[3] !== undefined)) return INVALID + text;

    let hours = Number(match[1]);
    if (format === '12h') hours = (hours % 12) + (match[4].toLowerCase() === 'pm' ? 12 : 0);
    return `${String(hours).padStart(2, '0')}:${match[2]}${match[3] === undefined ? '' : `:${match[3]}`}`;
}

export function formatClockDisplay(value, format) {
    if (typeof value !== 'string') return '';
    if (value.startsWith(INVALID)) return value.slice(INVALID.length);
    const match = value.match(/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/);
    if (!match) return value;
    if (format === '24h') return value;
    const hour = Number(match[1]);
    return `${String(hour % 12 || 12).padStart(2, '0')}:${match[2]}${match[3] === undefined ? '' : `:${match[3]}`} ${hour < 12 ? 'AM' : 'PM'}`;
}

export function architectClockInput(format, seconds) {
    return {
        value: null,
        text: '',
        editing: false,
        init() {
            this.$watch('value', value => {
                if (!this.editing) this.text = formatClockDisplay(value, format);
            });
        },
        input(text) {
            this.text = text;
            this.value = parseClockDisplay(text, format, seconds);
        },
        blur() {
            this.editing = false;
            this.text = formatClockDisplay(this.value, format);
        },
    };
}

export function registerArchitectClockInput(Alpine) {
    Alpine.data('architectClockInput', architectClockInput);
}
