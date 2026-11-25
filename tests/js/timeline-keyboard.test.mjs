import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectTimelineKey(');
const key = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectTimelineKey;`)();

const segment = { start: 10, end: 30 };

test('arrows move the whole segment, keeping its length', () => {
    assert.deepEqual(key('ArrowRight', {}, segment, 100, 1), { start: 11, end: 31 });
    assert.deepEqual(key('ArrowLeft', {}, segment, 100, 1), { start: 9, end: 29 });
});

test('Shift resizes the end and Alt resizes the start', () => {
    assert.deepEqual(key('ArrowRight', { shiftKey: true }, segment, 100, 1), { start: 10, end: 31 });
    assert.deepEqual(key('ArrowLeft', { shiftKey: true }, segment, 100, 1), { start: 10, end: 29 });
    assert.deepEqual(key('ArrowLeft', { altKey: true }, segment, 100, 1), { start: 9, end: 30 });
    assert.deepEqual(key('ArrowRight', { altKey: true }, segment, 100, 1), { start: 11, end: 30 });
});

test('results are clamped to the timeline and a segment never collapses', () => {
    assert.deepEqual(key('ArrowLeft', {}, { start: 0, end: 20 }, 100, 5), { start: 0, end: 20 });
    assert.deepEqual(key('ArrowRight', {}, { start: 80, end: 100 }, 100, 5), { start: 80, end: 100 });
    assert.deepEqual(key('ArrowLeft', { shiftKey: true }, { start: 10, end: 11 }, 100, 1), { start: 10, end: 11 });
    assert.deepEqual(key('ArrowRight', { altKey: true }, { start: 10, end: 11 }, 100, 1), { start: 10, end: 11 });
    assert.deepEqual(key('ArrowRight', { shiftKey: true }, { start: 10, end: 100 }, 100, 5), { start: 10, end: 100 });
});

test('Delete and Backspace remove; other keys are ignored', () => {
    assert.equal(key('Delete', {}, segment, 100, 1), 'remove');
    assert.equal(key('Backspace', {}, segment, 100, 1), 'remove');
    assert.equal(key('Enter', {}, segment, 100, 1), null);
    assert.equal(key('ArrowUp', {}, segment, 100, 1), null);
});

test('fractional steps do not leave floating point noise in the saved times', () => {
    assert.deepEqual(key('ArrowRight', {}, { start: 0, end: 12 }, 120, 1.2), { start: 1.2, end: 13.2 });
    assert.deepEqual(key('ArrowRight', {}, { start: 2.4, end: 14.4 }, 120, 1.2), { start: 3.6, end: 15.6 });
});
