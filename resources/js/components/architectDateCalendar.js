/**
 * Date calendar: a standalone month grid for choosing a date, several dates or a range.
 *
 * Used by <x-architect::date-calendar>. Dates are `YYYY-MM-DD` strings with no time and no time zone, so a chosen day is
 * the same day everywhere and day arithmetic never meets a daylight saving change. The grid is always Gregorian; the
 * locale only changes month and weekday names and numerals. "Today" is the current day in the given time zone.
 *
 * The rules below are pure so they are testable without a DOM.
 */
import { architectCalendarFormat, architectCalendarKeyTarget, architectCalendarParse } from './architectCalendar.js';

const DAY = 86400000;

const addDays = (iso, days) => architectCalendarFormat(new Date(architectCalendarParse(iso).getTime() + days * DAY));

/**
 * The weeks of a month, each a list of seven days. Always six weeks so the grid does not change height between months.
 *
 * @param {number} year
 * @param {number} month  0 for January
 * @param {number} weekStartsOn  0 for Sunday ... 6 for Saturday
 * @returns {Array<Array<{iso: string, day: number, inMonth: boolean}>>}
 */
export function architectDateCalendarWeeks(year, month, weekStartsOn = 1) {
    const first = new Date(Date.UTC(year, month, 1));
    const lead = (first.getUTCDay() - weekStartsOn + 7) % 7;
    const start = first.getTime() - lead * DAY;
    const weeks = [];

    for (let week = 0; week < 6; week++) {
        const days = [];
        for (let dayIndex = 0; dayIndex < 7; dayIndex++) {
            const date = new Date(start + (week * 7 + dayIndex) * DAY);
            days.push({ iso: architectCalendarFormat(date), day: date.getUTCDate(), inMonth: date.getUTCMonth() === month });
        }
        weeks.push(days);
    }

    return weeks;
}

/**
 * Whether a day cannot be chosen: before `min`, after `max`, listed in `disabled`, or on a disabled weekday.
 *
 * @param {string} iso
 * @param {{min?: string|null, max?: string|null, disabled?: string[], disabledWeekdays?: number[]}} rules
 */
export function architectDateCalendarDisabled(iso, { min = null, max = null, disabled = [], disabledWeekdays = [] } = {}) {
    if (min !== null && iso < min) return true;
    if (max !== null && iso > max) return true;
    if (disabled.includes(iso)) return true;

    return disabledWeekdays.includes(architectCalendarParse(iso).getUTCDay());
}

/** Moves a day into `[min, max]`. */
export function architectDateCalendarClamp(iso, { min = null, max = null } = {}) {
    if (min !== null && iso < min) return min;
    if (max !== null && iso > max) return max;

    return iso;
}

/**
 * The value after choosing `iso`.
 *
 * - single: the day.
 * - multiple: the day is added, or removed if it was chosen; the list stays sorted.
 * - range: the first choice starts a range; a later day on or after the start ends it; an earlier day, or a choice after a
 *   complete range, starts again. A range that would include a disabled day starts again from the chosen day instead.
 *
 * @param {string|string[]|{start: string|null, end: string|null}|null} value
 * @param {string} iso
 * @param {'single'|'multiple'|'range'} mode
 * @param {object} rules  as architectDateCalendarDisabled
 */
export function architectDateCalendarSelect(value, iso, mode, rules = {}) {
    if (mode === 'single') return iso;

    if (mode === 'multiple') {
        const list = Array.isArray(value) ? value : [];

        return (list.includes(iso) ? list.filter((day) => day !== iso) : [...list, iso]).sort();
    }

    const range = value && typeof value === 'object' && !Array.isArray(value) ? value : { start: null, end: null };
    if (range.start === null || range.end !== null || iso < range.start) return { start: iso, end: null };

    for (let day = range.start; day <= iso; day = addDays(day, 1)) {
        if (architectDateCalendarDisabled(day, rules)) return { start: iso, end: null };
    }

    return { start: range.start, end: iso };
}

/** Whether a day is chosen, or inside a chosen (or being previewed) range. */
export function architectDateCalendarState(iso, value, mode, preview = null) {
    if (mode === 'single') return { selected: value === iso, start: false, end: false, between: false };
    if (mode === 'multiple') return { selected: Array.isArray(value) && value.includes(iso), start: false, end: false, between: false };

    const start = value?.start ?? null;
    const end = value?.end ?? preview;
    if (start === null) return { selected: false, start: false, end: false, between: false };
    const last = end !== null && end >= start ? end : null;

    return {
        selected: iso === start || iso === last,
        start: iso === start,
        end: last !== null && iso === last,
        between: last !== null && iso > start && iso < last,
    };
}

/** The value as the strings a form posts: one date, a list, or the two ends of a range (empty when not chosen). */
export function architectDateCalendarFields(value, mode) {
    if (mode === 'single') return typeof value === 'string' && value !== '' ? [['', value]] : [];
    if (mode === 'multiple') return (Array.isArray(value) ? value : []).map((day) => ['[]', day]);

    return value?.start ? [['[start]', value.start], ...(value.end ? [['[end]', value.end]] : [])] : [];
}

const todayIn = (timeZone) => {
    try {
        const parts = new Intl.DateTimeFormat('en-CA', { timeZone: timeZone || undefined, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
        return parts;
    } catch {
        return architectCalendarFormat(new Date());
    }
};

export function architectDateCalendar({
    mode = 'single', value = null, min = null, max = null, disabled = [], disabledWeekdays = [], weekStartsOn = 1,
    locale = undefined, timeZone = null, name = '', labels = {},
} = {}) {
    // The server sends null for "not set"; Intl only treats undefined as the default.
    locale = locale ?? undefined;
    const rules = { min, max, disabled, disabledWeekdays };
    let root = null;
    const initialFocus = () => {
        const chosen = mode === 'single' ? value : mode === 'multiple' ? value?.[0] : value?.start;

        return architectDateCalendarClamp(chosen || todayIn(timeZone), rules);
    };

    return {
        mode,
        value,
        focused: null,
        viewYear: 0,
        viewMonth: 0,
        preview: null,
        today: todayIn(timeZone),
        weeks: [],
        announcement: '',

        init() {
            root = this.$root;
            this.focused = initialFocus();
            this.showMonthOf(this.focused);
        },

        format(options, iso) {
            return new Intl.DateTimeFormat(locale, { calendar: 'gregory', timeZone: 'UTC', ...options }).format(architectCalendarParse(iso));
        },

        get monthLabel() {
            return this.format({ month: 'long', year: 'numeric' }, architectCalendarFormat(new Date(Date.UTC(this.viewYear, this.viewMonth, 1))));
        },

        get monthNames() {
            return Array.from({ length: 12 }, (_, index) => this.format({ month: 'long' }, architectCalendarFormat(new Date(Date.UTC(2024, index, 1)))));
        },

        get weekdays() {
            // 2023-01-01 is a Sunday.
            return Array.from({ length: 7 }, (_, index) => {
                const iso = architectCalendarFormat(new Date(Date.UTC(2023, 0, 1 + ((index + weekStartsOn) % 7))));

                return { short: this.format({ weekday: 'short' }, iso), long: this.format({ weekday: 'long' }, iso) };
            });
        },

        get years() {
            const base = this.viewYear;
            const from = min ? Number(min.slice(0, 4)) : base - 100;
            const to = max ? Number(max.slice(0, 4)) : base + 100;

            return Array.from({ length: to - from + 1 }, (_, index) => from + index);
        },

        numeral(day) {
            return new Intl.NumberFormat(locale, { useGrouping: false }).format(day);
        },

        dayLabel(iso) {
            return this.format({ weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }, iso);
        },

        showMonthOf(iso) {
            const date = architectCalendarParse(iso);
            this.viewYear = date.getUTCFullYear();
            this.viewMonth = date.getUTCMonth();
            this.weeks = architectDateCalendarWeeks(this.viewYear, this.viewMonth, weekStartsOn);
        },

        goToMonth(offset) {
            const target = new Date(Date.UTC(this.viewYear, this.viewMonth + offset, 1));
            this.setView(target.getUTCFullYear(), target.getUTCMonth());
        },

        setView(year, month) {
            this.viewYear = year;
            this.viewMonth = month;
            this.weeks = architectDateCalendarWeeks(year, month, weekStartsOn);
            this.announcement = this.monthLabel;
            // Keep a focusable day in the grid that is shown.
            if (!this.weeks.flat().some((day) => day.iso === this.focused && day.inMonth)) {
                const day = Math.min(architectCalendarParse(this.focused).getUTCDate(), new Date(Date.UTC(year, month + 1, 0)).getUTCDate());
                this.focused = architectDateCalendarClamp(architectCalendarFormat(new Date(Date.UTC(year, month, day))), rules);
            }
        },

        isDisabled(iso) {
            return architectDateCalendarDisabled(iso, rules);
        },

        state(iso) {
            return architectDateCalendarState(iso, this.value, this.mode, this.preview);
        },

        choose(iso) {
            if (this.isDisabled(iso)) return;
            this.focused = iso;
            this.value = architectDateCalendarSelect(this.value, iso, this.mode, rules);
            this.preview = null;
            if (!this.weeks.flat().some((day) => day.iso === iso && day.inMonth)) this.showMonthOf(iso);
            this.$dispatch('architect:date-calendar:change', { name, mode: this.mode, value: this.value });
            this.announcement = this.describe();
        },

        describe() {
            if (this.mode === 'single') return this.value ? this.dayLabel(this.value) : '';
            if (this.mode === 'multiple') return (labels.selectedCount ?? ':count').replace(':count', String(this.value?.length ?? 0));
            if (!this.value?.start) return '';

            return this.value.end
                ? (labels.rangeSelected ?? ':start – :end').replace(':start', this.dayLabel(this.value.start)).replace(':end', this.dayLabel(this.value.end))
                : (labels.rangeStarted ?? ':start').replace(':start', this.dayLabel(this.value.start));
        },

        hover(iso) {
            this.preview = this.mode === 'range' && this.value?.start && !this.value.end && !this.isDisabled(iso) ? iso : null;
        },

        key(event) {
            const rtl = getComputedStyle(root).direction === 'rtl';
            let key = event.key;
            if (rtl && key === 'ArrowLeft') key = 'ArrowRight';
            else if (rtl && key === 'ArrowRight') key = 'ArrowLeft';

            if (key === 'Enter' || key === ' ') {
                event.preventDefault();
                this.choose(this.focused);
                return;
            }
            const target = architectCalendarKeyTarget(key, this.focused, weekStartsOn, event.shiftKey);
            if (target === null) return;
            event.preventDefault();
            this.focused = architectDateCalendarClamp(target, rules);
            const date = architectCalendarParse(this.focused);
            if (date.getUTCFullYear() !== this.viewYear || date.getUTCMonth() !== this.viewMonth) {
                this.viewYear = date.getUTCFullYear();
                this.viewMonth = date.getUTCMonth();
                this.weeks = architectDateCalendarWeeks(this.viewYear, this.viewMonth, weekStartsOn);
                this.announcement = this.monthLabel;
            }
            const focusedDay = this.focused;
            this.$nextTick(() => root?.querySelector(`[data-date="${focusedDay}"]`)?.focus());
            this.hover(this.focused);
        },

        fields() {
            return architectDateCalendarFields(this.value, this.mode).map(([suffix, day]) => ({ name: name + suffix, value: day }));
        },

        clear() {
            this.value = this.mode === 'single' ? null : this.mode === 'multiple' ? [] : { start: null, end: null };
            this.preview = null;
            this.$dispatch('architect:date-calendar:change', { name, mode: this.mode, value: this.value });
            this.announcement = labels.cleared ?? '';
        },
    };
}

export function registerArchitectDateCalendar(Alpine) {
    Alpine.data('architectDateCalendar', architectDateCalendar);
}
