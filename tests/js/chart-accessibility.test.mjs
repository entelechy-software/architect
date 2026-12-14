import { test } from 'node:test';
import assert from 'node:assert/strict';
import { tidyChartAccessibility } from '../../resources/js/components/architectChartAccessibility.js';

const svgElement = () => {
    const attrs = { tabindex: '0' };

    return { attrs, getAttribute: (name) => attrs[name] ?? null, setAttribute: (name, value) => { attrs[name] = String(value); }, removeAttribute: (name) => { delete attrs[name]; } };
};

test('the drawing leaves the tab order and the accessibility tree', () => {
    const svg = svgElement();
    tidyChartAccessibility({ querySelectorAll: (selector) => (selector === 'svg.apexcharts-svg' ? [svg] : []) });

    assert.equal(svg.getAttribute('tabindex'), null);
    assert.equal(svg.getAttribute('aria-hidden'), 'true');
    assert.equal(svg.getAttribute('focusable'), 'false');
});

test('running it again changes nothing further', () => {
    const svg = svgElement();
    const root = { querySelectorAll: () => [svg] };
    tidyChartAccessibility(root);
    tidyChartAccessibility(root);

    assert.equal(svg.getAttribute('aria-hidden'), 'true');
});
