import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/datePickerOptions.js', import.meta.url), 'utf8');
const { datePickerOptions, datePickerDialogOptions } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const rect = (top, left, height, width) => ({ top, left, bottom: top + height, right: left + width, height, width });

function fakeDialog({ box = rect(50, 100, 600, 500), scrollTop = 0 } = {}) {
    const listeners = [];
    return {
        listeners,
        clientTop: 1,
        clientLeft: 1,
        clientWidth: box.width - 2,
        scrollTop,
        scrollLeft: 0,
        getBoundingClientRect: () => box,
        addEventListener: (type, fn) => listeners.push({ type, fn }),
        removeEventListener: (type, fn) => listeners.splice(listeners.findIndex((l) => l.fn === fn), 1),
    };
}

function fakeCalendar(height = 300, width = 300) {
    const classes = new Set();
    return {
        offsetHeight: height,
        offsetWidth: width,
        style: {},
        classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)), has: (name) => classes.has(name) },
        contains: () => false,
    };
}

const inputIn = (dialog, fieldRect) => ({
    closest: (selector) => (selector === 'dialog' ? dialog : null),
    getBoundingClientRect: () => fieldRect,
});

test('every picker uses flatpickr\'s own calendar on phones, and the dialog options inside a dialog', () => {
    assert.deepEqual(datePickerOptions({ closest: () => null }), { disableMobile: true });
    assert.deepEqual(datePickerOptions(undefined), { disableMobile: true });
    const dialog = fakeDialog();
    const options = datePickerOptions(inputIn(dialog, rect(150, 140, 36, 200)));
    assert.equal(options.disableMobile, true);
    assert.equal(options.appendTo, dialog);
    assert.equal(typeof options.position, 'function');
});

test('outside a dialog flatpickr keeps its defaults', () => {
    assert.deepEqual(datePickerDialogOptions({ closest: () => null }), {});
    assert.deepEqual(datePickerDialogOptions(null), {});
    assert.deepEqual(datePickerDialogOptions({}), {});
});

test('inside a dialog the calendar is appended to it and placed under the field', () => {
    globalThis.window = { innerHeight: 800 };
    const dialog = fakeDialog({ scrollTop: 20 });
    const input = inputIn(dialog, rect(150, 140, 36, 200));
    const options = datePickerDialogOptions(input);
    assert.equal(options.appendTo, dialog);

    const calendar = fakeCalendar();
    const self = { calendarContainer: calendar, _input: input, isOpen: true, _positionCalendar: () => {} };
    options.position(self);
    // field.bottom (186) + 2 - dialog padding-box top (51) + scrollTop (20)
    assert.equal(calendar.style.top, '157px');
    // field.left (140) - dialog padding-box left (101)
    assert.equal(calendar.style.left, '39px');
    assert.ok(calendar.classList.has('arrowTop'));
    assert.ok(!calendar.classList.has('arrowBottom'));
});

test('the calendar opens above the field when there is no room below', () => {
    globalThis.window = { innerHeight: 800 };
    const dialog = fakeDialog();
    const input = inputIn(dialog, rect(500, 140, 36, 200));
    const options = datePickerDialogOptions(input);
    const calendar = fakeCalendar();
    options.position({ calendarContainer: calendar, _input: input });
    // field.top (500) - height (300) - 2 - 51
    assert.equal(calendar.style.top, '147px');
    assert.ok(calendar.classList.has('arrowBottom'));
});

test('the calendar stays inside the dialog horizontally', () => {
    globalThis.window = { innerHeight: 800 };
    const dialog = fakeDialog();
    const input = inputIn(dialog, rect(150, 450, 36, 140));
    const options = datePickerDialogOptions(input);
    const calendar = fakeCalendar();
    options.position({ calendarContainer: calendar, _input: input });
    // clientWidth (498) - calendar width (300)
    assert.equal(calendar.style.left, '198px');
});

test('it follows the field while the dialog scrolls, and stops on destroy', () => {
    globalThis.window = { innerHeight: 800 };
    const dialog = fakeDialog();
    const input = inputIn(dialog, rect(150, 140, 36, 200));
    const options = datePickerDialogOptions(input);
    let repositioned = 0;
    const self = { calendarContainer: fakeCalendar(), _input: input, isOpen: true, _positionCalendar: () => repositioned++ };
    options.position(self);
    options.position(self);
    assert.equal(dialog.listeners.length, 1);
    dialog.listeners[0].fn({ target: {} });
    assert.equal(repositioned, 1);
    self.isOpen = false;
    dialog.listeners[0].fn({ target: {} });
    assert.equal(repositioned, 1);
    options.onDestroy();
    assert.equal(dialog.listeners.length, 0);
});
