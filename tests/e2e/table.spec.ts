import { afterLivewire, expect, open, resetData, test } from './support/fixtures';

/*
 * Inline editing on /table: the name and budget refer to each other, so clicking either opens the whole row; the
 * status stands alone, so clicking it edits that cell. Active is a toggle switch.
 */

test.beforeEach(async ({ page }) => {
    await resetData(page);
    await open(page, '/table');
});

test('row edit saves every field of the row', async ({ page }) => {
    const row = page.getByRole('row').filter({ hasText: 'Apollo guidance' });
    await row.getByText('Apollo guidance').click();

    const name = row.getByRole('textbox').first();
    await expect(name).toHaveValue('Apollo guidance');
    await name.fill('Apollo guidance computer');
    await row.getByRole('spinbutton').fill('125000');
    await afterLivewire(page, () => row.getByRole('button', { name: 'Save row' }).click());

    const saved = page.getByRole('row').filter({ hasText: 'Apollo guidance computer' });
    await expect(saved).toContainText('125000');

    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: 'Apollo guidance computer' })).toContainText('125000');
});

test('row edit cancel leaves the row as it was', async ({ page }) => {
    const row = page.getByRole('row').filter({ hasText: 'Enigma archive' });
    await row.getByText('Enigma archive').click();
    await row.getByRole('textbox').first().fill('Something else');
    await row.getByRole('button', { name: 'Cancel' }).click();
    await expect(row.getByRole('textbox')).toHaveCount(0);
    await expect(row).toContainText('Enigma archive');
});

test('a cell edit saves just that cell', async ({ page }) => {
    const row = page.getByRole('row').filter({ hasText: 'Difference engine' });
    await row.getByText('planned', { exact: true }).click();
    const select = row.getByRole('combobox');
    await expect(select).toBeVisible();
    // Choosing an option saves the cell.
    await afterLivewire(page, () => select.selectOption('done'));
    await expect(select).toBeHidden();

    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: 'Difference engine' })).toContainText('done');
});

test('a toggle flips its value and keeps it', async ({ page }) => {
    const row = page.getByRole('row').filter({ hasText: 'Bletchley index' });
    const toggle = row.getByRole('switch');
    await expect(toggle).not.toBeChecked();

    await afterLivewire(page, () => toggle.click());
    await expect(toggle).toBeChecked();

    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: 'Bletchley index' }).getByRole('switch')).toBeChecked();
});
