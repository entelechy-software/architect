import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectTypedTextCharacters, architectTypedTextInitialState, architectTypedTextStep } from '../../resources/js/components/architectTypedText.js';

const options = (counts, loop = false) => ({ counts, loop, typeSpeed: 60, deleteSpeed: 30, pause: 1000, gap: 200 });

/** Runs the machine to the end (or `max` steps) and returns what it showed and the delays. */
function run(counts, loop, max = 200) {
    let state = architectTypedTextInitialState();
    const frames = [];
    for (let i = 0; i < max; i++) {
        const step = architectTypedTextStep(state, options(counts, loop));
        state = step.state;
        frames.push({ index: state.index, length: state.length, phase: state.phase, delay: step.delay });
        if (step.delay === null) break;
    }
    return frames;
}

test('a single string that does not loop is typed one character at a time and stays', () => {
    const frames = run([3]);
    assert.deepEqual(frames.map((f) => f.length), [1, 2, 3]);
    assert.deepEqual(frames.map((f) => f.delay), [60, 60, null]);
    assert.equal(frames.at(-1).phase, 'done');
});

test('several strings without a loop: each is typed, held and deleted, and the last one stays', () => {
    const frames = run([2, 2]);
    const trail = frames.map((f) => `${f.index}:${f.length}:${f.phase}`);
    assert.deepEqual(trail, ['0:1:typing', '0:2:holding', '0:2:deleting', '0:1:deleting', '1:0:typing', '1:1:typing', '1:2:done']);
    assert.equal(frames.at(-1).delay, null);
});

test('holding waits for the pause, deleting runs at the delete speed, and the next string starts after the gap', () => {
    const frames = run([2, 2]);
    assert.equal(frames.find((f) => f.phase === 'holding').delay, 1000);
    assert.equal(frames.find((f) => f.phase === 'deleting').delay, 30);
    assert.equal(frames.find((f) => f.index === 1 && f.length === 0).delay, 200);
});

test('a loop never finishes and goes back to the first string', () => {
    const frames = run([2, 1], true, 60);
    assert.equal(frames.length, 60, 'it kept going');
    assert.ok(frames.every((f) => f.delay !== null));
    const indexes = frames.map((f) => f.index);
    assert.ok(indexes.includes(0) && indexes.includes(1));
    assert.equal(indexes.slice(1).filter((v, i) => v === 0 && indexes[i] === 1).length >= 1, true, 'wrapped from the last to the first');
});

test('a looping single string types, holds, deletes and types again', () => {
    const frames = run([2], true, 12);
    assert.deepEqual(frames.map((f) => `${f.length}:${f.phase}`).slice(0, 7), ['1:typing', '2:holding', '2:deleting', '1:deleting', '0:typing', '1:typing', '2:holding']);
});

test('the length is never negative or past the end', () => {
    for (const loop of [true, false]) {
        run([1, 3, 2], loop, 120).forEach((f) => assert.ok(f.length >= 0 && f.length <= [1, 3, 2][f.index]));
    }
});

test('a finished animation stays finished', () => {
    const done = { index: 0, length: 3, phase: 'done' };
    const step = architectTypedTextStep(done, options([3]));
    assert.deepEqual(step, { state: done, delay: null });
});

test('an empty list of counts does not throw', () => {
    assert.doesNotThrow(() => architectTypedTextStep(architectTypedTextInitialState(), options([])));
});

test('characters are what a person sees: emoji and accents are not cut in half', () => {
    assert.deepEqual(architectTypedTextCharacters('abc'), ['a', 'b', 'c']);
    assert.equal(architectTypedTextCharacters('a😀b').length, 3);
    assert.equal(architectTypedTextCharacters('e\u0301x').length, 2);
    assert.equal(architectTypedTextCharacters('👨‍👩‍👧').length, 1);
    assert.deepEqual(architectTypedTextCharacters(''), []);
});
