import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ARCHITECT_BREAKPOINTS, architectResponsiveApply, architectResponsiveConfig, architectResponsiveValue } from '../../resources/js/components/architectResponsive.js';

const widthMatcher = (width) => (breakpoint) => width >= ARCHITECT_BREAKPOINTS[breakpoint];

// A stand-in element: attributes in a map, enough of the DOM API for the helpers.
function fakeEl(attributes) {
    const attrs = new Map(Object.entries(attributes));
    return {
        getAttribute: (name) => (attrs.has(name) ? attrs.get(name) : null),
        setAttribute: (name, value) => attrs.set(name, String(value)),
        removeAttribute: (name) => attrs.delete(name),
        attrs,
    };
}

test('the breakpoints are the Tailwind min-widths', () => {
    assert.deepEqual(ARCHITECT_BREAKPOINTS, { sm: 640, md: 768, lg: 1024, xl: 1280, '2xl': 1536 });
});

test('below the smallest breakpoint the base value stays', () => {
    assert.equal(architectResponsiveValue({ lg: 'md' }, widthMatcher(500), 'sm'), 'sm');
    assert.equal(architectResponsiveValue({ lg: 'md' }, widthMatcher(1023), 'sm'), 'sm');
});

test('the largest matching breakpoint wins, mobile first', () => {
    const map = { md: 'a', xl: 'c', lg: 'b' };
    assert.equal(architectResponsiveValue(map, widthMatcher(800), 'x'), 'a');
    assert.equal(architectResponsiveValue(map, widthMatcher(1100), 'x'), 'b');
    assert.equal(architectResponsiveValue(map, widthMatcher(1400), 'x'), 'c');
    assert.equal(architectResponsiveValue(map, widthMatcher(2000), 'x'), 'c');
});

test('a breakpoint that is not set inherits the one below it', () => {
    assert.equal(architectResponsiveValue({ md: 'a', xl: 'c' }, widthMatcher(1100), 'x'), 'a');
});

test('the config keeps only plain data-* attributes mapped to breakpoint strings', () => {
    const el = fakeEl({ 'data-arch-responsive': JSON.stringify({ 'data-size': { lg: 'md', huge: 'x', md: 3 }, onclick: { lg: 'x' }, 'data-arch-responsive': { lg: 'x' }, 'data-p': 'nope', 'data-q': ['a'], 'data-empty': { huge: 'x' } }) });

    assert.deepEqual(architectResponsiveConfig(el), { 'data-size': { lg: 'md' } });
});

test('a broken or missing config is empty', () => {
    assert.deepEqual(architectResponsiveConfig(fakeEl({})), {});
    assert.deepEqual(architectResponsiveConfig(fakeEl({ 'data-arch-responsive': '{nope' })), {});
    assert.deepEqual(architectResponsiveConfig(fakeEl({ 'data-arch-responsive': 'null' })), {});
    assert.deepEqual(architectResponsiveConfig(fakeEl({ 'data-arch-responsive': '[1]' })), {});
});

test('applying sets the attribute for the width and puts the base back when the screen shrinks', () => {
    const el = fakeEl({ 'data-size': 'sm', 'data-arch-responsive': JSON.stringify({ 'data-size': { lg: 'lg' } }) });

    architectResponsiveApply(el, widthMatcher(500));
    assert.equal(el.getAttribute('data-size'), 'sm');

    architectResponsiveApply(el, widthMatcher(1200));
    assert.equal(el.getAttribute('data-size'), 'lg');

    architectResponsiveApply(el, widthMatcher(500));
    assert.equal(el.getAttribute('data-size'), 'sm');
});

test('a re-render that restores the server value is overridden again, and a new server value becomes the base', () => {
    const el = fakeEl({ 'data-size': 'sm', 'data-arch-responsive': JSON.stringify({ 'data-size': { lg: 'lg' } }) });

    architectResponsiveApply(el, widthMatcher(1200));
    assert.equal(el.getAttribute('data-size'), 'lg');

    el.setAttribute('data-size', 'sm');
    architectResponsiveApply(el, widthMatcher(1200));
    assert.equal(el.getAttribute('data-size'), 'lg', 'the server put sm back; the breakpoint wins again');

    el.setAttribute('data-size', 'md');
    architectResponsiveApply(el, widthMatcher(500));
    assert.equal(el.getAttribute('data-size'), 'md', 'a new server value is the new base');
});

test('an attribute the element did not have is added at the breakpoint and removed below it', () => {
    const el = fakeEl({ 'data-arch-responsive': JSON.stringify({ 'data-arch-p': { md: 'lg' } }) });

    architectResponsiveApply(el, widthMatcher(900));
    assert.equal(el.getAttribute('data-arch-p'), 'lg');

    architectResponsiveApply(el, widthMatcher(300));
    assert.equal(el.getAttribute('data-arch-p'), null);
});

test('several attributes are handled independently', () => {
    const el = fakeEl({ 'data-size': 'sm', 'data-color': 'primary', 'data-arch-responsive': JSON.stringify({ 'data-size': { md: 'md' }, 'data-color': { xl: 'danger' } }) });

    architectResponsiveApply(el, widthMatcher(800));
    assert.deepEqual([el.getAttribute('data-size'), el.getAttribute('data-color')], ['md', 'primary']);

    architectResponsiveApply(el, widthMatcher(1300));
    assert.deepEqual([el.getAttribute('data-size'), el.getAttribute('data-color')], ['md', 'danger']);
});
