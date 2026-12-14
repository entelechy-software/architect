import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectMenuMove, architectMenuTypeahead } from '../../resources/js/components/architectMenu.js';

test('arrows move among items and wrap; Home and End jump', () => {
    assert.equal(architectMenuMove('ArrowDown', 0, 3), 1);
    assert.equal(architectMenuMove('ArrowDown', 2, 3), 0);
    assert.equal(architectMenuMove('ArrowUp', 0, 3), 2);
    assert.equal(architectMenuMove('ArrowDown', -1, 3), 0);
    assert.equal(architectMenuMove('ArrowUp', -1, 3), 2);
    assert.equal(architectMenuMove('Home', 2, 3), 0);
    assert.equal(architectMenuMove('End', 0, 3), 2);
    assert.equal(architectMenuMove('x', 0, 3), null);
    assert.equal(architectMenuMove('ArrowDown', 0, 0), null);
});

test('typing finds the next item starting with the text, wrapping, and repeating a letter cycles', () => {
    const labels = ['Open', 'Open recent', 'Save', 'Share', 'Quit'];
    assert.equal(architectMenuTypeahead(labels, -1, 's'), 2);
    assert.equal(architectMenuTypeahead(labels, 2, 's'), 3, 'next S item after the current one');
    assert.equal(architectMenuTypeahead(labels, 3, 's'), 2, 'wraps');
    assert.equal(architectMenuTypeahead(labels, 0, 'ss'), 2, 'a repeated letter cycles');
    assert.equal(architectMenuTypeahead(labels, 0, 'sh'), 3, 'a longer buffer matches the whole prefix');
    assert.equal(architectMenuTypeahead(labels, 0, 'zz'), -1);
    assert.equal(architectMenuTypeahead(labels, 0, ''), -1);
});
