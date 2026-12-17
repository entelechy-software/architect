import { resetData, test } from './support/fixtures';
import { expectCleanLayout, type KnownIssue } from './support/layout';
import { enter, states } from './support/states';

/*
 * Geometry on every page and open state: no controls overlapping, none hidden under another layer, no text cut off
 * by its box, and no target under 24×24 px crowding another. KNOWN lists the issues not fixed yet.
 */
const KNOWN: KnownIssue[] = [];

test.beforeEach(async ({ page }) => {
    await resetData(page);
});

for (const state of states) {
    test(`${state.name} has no overlapping, hidden, clipped or crowded controls`, async ({ page }) => {
        await enter(page, state);
        await expectCleanLayout(page, { known: KNOWN });
    });
}
