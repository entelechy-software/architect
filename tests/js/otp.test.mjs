import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    return source.slice(start, source.indexOf('\n/**', start));
};
const apply = new Function(`${slice('architectOtpApply')}; return architectOtpApply;`)();
const keyMove = new Function(`${slice('architectOtpKey')}; return architectOtpKey;`)();
const otp = new Function('architectOtpApply', 'architectOtpKey', `${slice('architectOtp')}; return architectOtp;`)(apply, keyMove);

const empty = (n = 6) => Array.from({ length: n }, () => '');

test('typing a digit fills its box and moves on', () => {
    assert.deepEqual(apply(empty(), 0, '4'), { digits: ['4', '', '', '', '', ''], focus: 1 });
    assert.deepEqual(apply(empty(), 5, '9'), { digits: ['', '', '', '', '', '9'], focus: 5 });
});

test('non-digits are ignored and an empty value clears the box', () => {
    assert.deepEqual(apply(['1', '2', '', '', '', ''], 1, 'x'), { digits: ['1', '', '', '', '', ''], focus: 1 });
    assert.deepEqual(apply(empty(), 0, 'a-b'), { digits: empty(), focus: 0 });
});

test('a pasted or autofilled code spreads across the boxes and is trimmed to fit', () => {
    assert.deepEqual(apply(empty(), 0, '123 456'), { digits: ['1', '2', '3', '4', '5', '6'], focus: 5 });
    assert.deepEqual(apply(empty(), 4, '1234567'), { digits: ['', '', '', '', '1', '2'], focus: 5 });
    assert.deepEqual(apply(empty(), 0, '12'), { digits: ['1', '2', '', '', '', ''], focus: 2 });
});

test('overtyping a filled box replaces its digit', () => {
    assert.deepEqual(apply(['1', '2', '3', '', '', ''], 1, '9'), { digits: ['1', '9', '3', '', '', ''], focus: 2 });
});

test('keys: backspace steps back from an empty box, arrows and Home/End move, others are ignored', () => {
    const digits = ['1', '', '', '', '', ''];
    assert.deepEqual(keyMove('Backspace', 1, digits), { focus: 0, clearPrevious: true });
    assert.equal(keyMove('Backspace', 0, digits), null, 'the first box just clears itself');
    assert.equal(keyMove('Backspace', 0, ['1', '', '', '', '', '']), null);
    assert.equal(keyMove('Backspace', 1, ['1', '2', '', '', '', '']), null, 'a filled box is cleared by the browser');
    assert.deepEqual(keyMove('ArrowLeft', 0, digits), { focus: 0 });
    assert.deepEqual(keyMove('ArrowRight', 5, digits), { focus: 5 });
    assert.deepEqual(keyMove('ArrowRight', 2, digits), { focus: 3 });
    assert.deepEqual(keyMove('Home', 3, digits), { focus: 0 });
    assert.deepEqual(keyMove('End', 3, digits), { focus: 5 });
    assert.equal(keyMove('Tab', 2, digits), null);
    assert.equal(keyMove('7', 2, digits), null);
});

function component(options = {}) {
    const synced = [];
    const submitted = [];
    const focused = [];
    const c = otp({ wireField: 'formData.code', length: 4, ...options });
    const boxes = Array.from({ length: 4 }, (_, i) => ({ value: '', dataset: { otpIndex: String(i) }, focus: () => focused.push(i) }));
    c.$wire = { get: () => '', set: (f, v) => synced.push([f, v]), submit: () => submitted.push(true) };
    c.$el = c.groupEl = { querySelectorAll: () => boxes };
    c.init();

    return { c, boxes, synced, submitted, focused };
}

test('typing syncs the joined value to Livewire and focuses the next box', () => {
    const { c, boxes, synced, focused } = component();
    boxes[0].value = '7';
    c.onInput({ target: boxes[0] });

    assert.deepEqual(synced.at(-1), ['formData.code', '7']);
    assert.equal(focused.at(-1), 1);
    assert.equal(boxes[0].value, '7');
});

test('pasting spreads the code and does not submit unless asked to', () => {
    const { c, boxes, synced, submitted } = component();
    let prevented = false;
    c.onPaste({ target: boxes[0], preventDefault: () => { prevented = true; }, clipboardData: { getData: () => '12 34' } });

    assert.equal(prevented, true);
    assert.deepEqual(synced.at(-1), ['formData.code', '1234']);
    assert.deepEqual(boxes.map((b) => b.value), ['1', '2', '3', '4']);
    assert.deepEqual(submitted, []);
});

test('submitOnComplete submits once every box is filled, and only then', () => {
    const { c, boxes, submitted } = component({ submitOnComplete: true });
    c.onPaste({ target: boxes[0], preventDefault() {}, clipboardData: { getData: () => '123' } });
    assert.deepEqual(submitted, []);

    c.onPaste({ target: boxes[3], preventDefault() {}, clipboardData: { getData: () => '4' } });
    assert.deepEqual(submitted, [true]);
});

test('backspace in an empty box clears the previous digit and moves back', () => {
    const { c, boxes, synced, focused } = component();
    c.onPaste({ target: boxes[0], preventDefault() {}, clipboardData: { getData: () => '12' } });
    let prevented = false;
    c.onKey({ key: 'Backspace', target: boxes[2], preventDefault: () => { prevented = true; } });

    assert.equal(prevented, true);
    assert.deepEqual(c.digits, ['1', '', '', '']);
    assert.deepEqual(synced.at(-1), ['formData.code', '1']);
    assert.equal(focused.at(-1), 1);
});

test('an existing value is shown on init', () => {
    const c = otp({ wireField: 'formData.code', length: 4 });
    const boxes = Array.from({ length: 4 }, () => ({ value: '', dataset: {} }));
    boxes.forEach((b, i) => { b.dataset.otpIndex = String(i); });
    c.$wire = { get: () => '98' };
    c.$el = c.groupEl = { querySelectorAll: () => boxes };
    c.init();

    assert.deepEqual(boxes.map((b) => b.value), ['9', '8', '', '']);
});
