import { expect, resetData, test } from './support/fixtures';
import { enter, states } from './support/states';

/*
 * Screenshot baselines for the key states, to catch spacing and alignment regressions the geometry checks allow.
 *
 * Fonts and anti-aliasing differ between operating systems, so baselines exist for Linux only and are made in CI:
 * the e2e job runs with --update-snapshots=missing and uploads what it wrote as the `e2e-baselines` artifact, to be
 * committed under tests/e2e/__screenshots__. Elsewhere these tests are skipped unless E2E_VISUAL=1.
 */
test.skip(process.platform !== 'linux' && !process.env.E2E_VISUAL, 'screenshot baselines are made and compared on Linux');

const KEY_STATES = ['table', 'table, modal open', 'table, row edit open', 'slide-over open', 'form', 'dashboard', 'toast shown'];

test.beforeEach(async ({ page }) => {
    await resetData(page);
});

for (const state of states.filter((s) => KEY_STATES.includes(s.name))) {
    test(`${state.name} looks the same`, async ({ page }) => {
        await enter(page, state);
        await expect(page).toHaveScreenshot(`${state.name.replace(/[^a-z0-9]+/gi, '-')}.png`, {
            fullPage: true,
            // Anything that shows the current date or time, and the blinking spinner of a live refresh.
            mask: [page.locator('time, [datetime], [data-relative-time], .arch-date-filter__range, .mt-refresh-spinner')],
        });
    });
}
