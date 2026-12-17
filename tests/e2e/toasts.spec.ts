import { expect, open, test } from './support/fixtures';

/* Toasts raised from the server and from JavaScript appear, can be dismissed, and go away on their own. */

test.beforeEach(async ({ page }) => {
    await open(page, '/toasts');
});

for (const severity of ['success', 'info', 'warning', 'error']) {
    test(`a ${severity} toast from the server appears and can be dismissed`, async ({ page }) => {
        await page.getByRole('button', { name: `Show ${severity} toast` }).click();
        const toast = page.getByRole('alert').filter({ hasText: `${severity[0].toUpperCase()}${severity.slice(1)} toast from the server` });
        await expect(toast).toBeVisible();
        await toast.getByRole('button', { name: 'Dismiss' }).click();
        await expect(toast).toBeHidden();
    });
}

test('a toast goes away on its own', async ({ page }) => {
    await page.getByRole('button', { name: 'Show info toast' }).click();
    const toast = page.getByRole('alert').filter({ hasText: 'Info toast from the server' });
    await expect(toast).toBeVisible();
    await expect(toast).toBeHidden({ timeout: 8_000 });
});

test('window.architectToast shows a toast', async ({ page }) => {
    await page.getByRole('button', { name: 'Show JavaScript toast' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Saved from JavaScript' })).toBeVisible();
});
