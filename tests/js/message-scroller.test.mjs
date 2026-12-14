import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectMessageScrollerAtEdge, architectMessageScrollerPickAnchor, architectMessageScrollerPlan } from '../../resources/js/components/architectMessageScroller.js';

const plan = (overrides) => architectMessageScrollerPlan({
    scrollHeight: 1200, scrollTop: 600, clientHeight: 400, following: false, prepended: false, anchorShift: 0, ...overrides,
});

test('a follower is carried to the new bottom as content grows', () => {
    assert.equal(plan({ following: true }), 800);
});

test('a reader who scrolled away is left exactly where they are', () => {
    assert.equal(plan({ following: false, scrollTop: 300 }), 300);
});

test('older messages added above move the reader by exactly how far their message moved', () => {
    assert.equal(plan({ prepended: true, scrollTop: 40, anchorShift: 200 }), 240);
});

test('nothing more is added when the browser already kept the reader in place', () => {
    assert.equal(plan({ prepended: true, scrollTop: 240, anchorShift: 0 }), 240);
});

test('prepending wins over following so the reader is not thrown to the bottom', () => {
    assert.equal(plan({ prepended: true, following: true, scrollTop: 0, anchorShift: 200 }), 200);
});

test('content shorter than the viewport never asks for a negative position', () => {
    assert.equal(plan({ following: true, scrollHeight: 300, clientHeight: 400 }), 0);
});

test('the live edge allows a small slack and no more', () => {
    const at = (scrollTop) => architectMessageScrollerAtEdge({ scrollHeight: 1000, scrollTop, clientHeight: 400 }, 48);
    assert.equal(at(600), true);
    assert.equal(at(560), true);
    assert.equal(at(551), false);
});

test('the anchor is the first message that still reaches into the viewport', () => {
    const bottoms = [-300, -120, -1, 0, 20, 90, 260];
    assert.equal(architectMessageScrollerPickAnchor(bottoms.length, (i) => bottoms[i]), 4);
    assert.equal(architectMessageScrollerPickAnchor(3, () => -5), -1);
    assert.equal(architectMessageScrollerPickAnchor(0, () => 1), -1);
    assert.equal(architectMessageScrollerPickAnchor(3, () => 10), 0);
});
