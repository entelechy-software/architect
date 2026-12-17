import { readFile } from 'node:fs/promises';
import { expect, open, resetData, test } from './support/fixtures';
import { sharedStrings, sheetNames } from './support/xlsx';

/* The dashboard's Export button downloads its metrics and table sections as one Excel workbook, a sheet per section. */

test.beforeEach(async ({ page }) => {
    await resetData(page);
    await open(page, '/dashboard');
});

test('shows the metric cards and table sections', async ({ page }) => {
    await expect(page.getByText('Projects', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'By status' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Largest budgets' })).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'Apollo guidance' })).toContainText('120000');
});

test('the Excel export downloads a workbook with a sheet per section', async ({ page }) => {
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: /Export/ }).click(),
    ]);

    expect(download.suggestedFilename()).toMatch(/\.xlsx$/);
    const bytes = await readFile(await download.path());
    expect(sheetNames(bytes)).toEqual(['Totals', 'By status', 'Largest budgets']);
    expect(sharedStrings(bytes)).toEqual(expect.arrayContaining(['Metric', 'Projects', 'Budget', 'active', 'Apollo guidance']));
});
