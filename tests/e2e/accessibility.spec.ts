import { expectAccessible, type KnownViolation } from './support/a11y';
import { resetData, test } from './support/fixtures';
import { enter, states } from './support/states';

/*
 * axe-core on every workbench page and every open state (modal, slide-over, dropdowns, row edit, toast), in both
 * themes and at both sizes. Serious and critical violations fail; KNOWN lists the ones not fixed yet, each with
 * where it is tracked.
 */
const KNOWN: (KnownViolation & { state: string })[] = [
    // axe measures a target's unobscured area, so a control half-covered by an open menu reads as too small. The
    // menu is meant to cover it; the same control passes with the menu closed.
    { state: 'table, lookup dropdown open', rule: 'target-size', target: '#form-switch-active', reason: 'covered by the open lookup list' },
    { state: 'table, columns menu open', rule: 'target-size', target: '[aria-label="Edit"]', reason: 'covered by the open columns menu' },
];

test.beforeEach(async ({ page }) => {
    await resetData(page);
});

for (const state of states) {
    test(`${state.name} has no serious accessibility violations`, async ({ page }, testInfo) => {
        await enter(page, state);
        await expectAccessible(page, testInfo, { known: KNOWN.filter((known) => known.state === state.name) });
    });
}
