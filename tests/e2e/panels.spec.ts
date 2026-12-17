import type { Locator, Page } from '@playwright/test';
import { afterLivewire, expect, open, resetData, test } from './support/fixtures';

/*
 * The table's create and edit form opens as a modal or a slide-over. While it is open, Tab and Shift+Tab stay inside
 * it; when it closes, by its button or by Escape, focus goes back to the control that opened it.
 */

/** Presses Tab (or Shift+Tab) more times than the dialog has controls and checks focus never leaves it. */
async function expectFocusTrapped(page: Page, dialog: Locator): Promise<void> {
    const count = await dialog.locator('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])').count();
    for (const key of ['Tab', 'Shift+Tab']) {
        for (let i = 0; i < count + 2; i++) {
            await page.keyboard.press(key);
            const inside = await dialog.evaluate((el) => el.contains(document.activeElement));
            expect(inside, `focus left the dialog after ${i + 1} × ${key}`).toBe(true);
        }
    }
}

async function expectFocused(locator: Locator): Promise<void> {
    await expect.poll(() => locator.evaluate((el) => el === document.activeElement), { message: 'focus went back to the trigger' }).toBe(true);
}

test.beforeEach(async ({ page }) => {
    await resetData(page);
});

for (const variant of [
    { path: '/table', mode: 'modal' },
    { path: '/table/slide-over', mode: 'slide-over' },
]) {
    test.describe(`${variant.mode} form panel`, () => {
        test('opens from New, traps focus, and closes with its button', async ({ page }) => {
            await open(page, variant.path);
            const trigger = page.getByRole('button', { name: 'New', exact: true });
            await trigger.focus();
            await page.keyboard.press('Enter');

            const dialog = page.getByRole('dialog', { name: /New Projects/ });
            await expect(dialog).toBeVisible();
            await expect.poll(() => dialog.evaluate((el) => el.contains(document.activeElement)), { message: 'focus moves into the dialog' }).toBe(true);
            await expectFocusTrapped(page, dialog);

            await dialog.getByRole('button', { name: 'Close' }).click();
            await expect(dialog).toBeHidden();
            await expectFocused(trigger);
        });

        test('closes on Escape and gives focus back', async ({ page }) => {
            await open(page, variant.path);
            const trigger = page.getByRole('button', { name: 'New', exact: true });
            await trigger.click();
            const dialog = page.getByRole('dialog', { name: /New Projects/ });
            await expect(dialog).toBeVisible();

            await page.keyboard.press('Escape');
            await expect(dialog).toBeHidden();
            await expectFocused(trigger);
        });

        test('creates a record', async ({ page }) => {
            await open(page, variant.path);
            await page.getByRole('button', { name: 'New', exact: true }).click();
            const dialog = page.getByRole('dialog', { name: /New Projects/ });
            await dialog.getByLabel('Name').fill('Zuse Z3');
            await dialog.getByLabel('Budget').fill('9000');
            await dialog.getByLabel('Status').selectOption('planned');
            await dialog.getByRole('button', { name: 'Create' }).click();

            await expect(dialog).toBeHidden();
            await expect(page.getByRole('row').filter({ hasText: 'Zuse Z3' })).toBeVisible();
        });
    });
}

test('the slide-over edits a row and gives focus back to its Edit button', async ({ page }) => {
    await open(page, '/table/slide-over');
    const row = page.getByRole('row').filter({ hasText: 'Bletchley index' });
    const edit = row.getByRole('button', { name: 'Edit' });
    await edit.click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.getByLabel('Name')).toHaveValue('Bletchley index');
    await expectFocusTrapped(page, dialog);

    await dialog.getByLabel('Budget').fill('46000');
    await afterLivewire(page, () => dialog.getByRole('button', { name: /Save/ }).click());
    await expect(dialog).toBeHidden();
    await expect(row).toContainText('46000');
    await expectFocused(edit);
});
