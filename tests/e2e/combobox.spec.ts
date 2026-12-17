import { expect, open, resetData, test } from './support/fixtures';

/*
 * The table form's lookup combobox: options come from the lookup endpoint; arrow keys, Home and End move the active
 * option, Enter picks it, and Escape closes the list without closing the dialog around it.
 */

test.beforeEach(async ({ page }) => {
    await resetData(page);
    await open(page, '/table');
    await page.getByRole('button', { name: 'New', exact: true }).click();
});

test('is driven by the keyboard', async ({ page }) => {
    const dialog = page.getByRole('dialog', { name: /New Projects/ });
    const trigger = dialog.getByRole('button', { name: 'Owner', exact: true });
    const search = dialog.getByRole('combobox', { name: 'Search Owner' });
    const listbox = dialog.getByRole('listbox', { name: 'Owner' });

    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(search).toBeFocused();
    await expect(listbox.getByRole('option', { name: 'Margaret Hamilton' })).toBeVisible();

    const active = async () => {
        const id = await search.getAttribute('aria-activedescendant');
        return id ? (await page.locator(`[id="${id}"]`).innerText()).trim() : null;
    };

    await page.keyboard.press('ArrowDown');
    expect(await active()).toBe('Ada Lovelace');
    await page.keyboard.press('ArrowDown');
    expect(await active()).toBe('Alan Turing');
    await page.keyboard.press('ArrowUp');
    expect(await active()).toBe('Ada Lovelace');
    await page.keyboard.press('ArrowUp');
    expect(await active(), 'wraps to the last option').toBe('Margaret Hamilton');
    await page.keyboard.press('Home');
    expect(await active()).toBe('Ada Lovelace');
    await page.keyboard.press('End');
    expect(await active()).toBe('Margaret Hamilton');

    await page.keyboard.press('Enter');
    await expect(listbox).toBeHidden();
    await expect(trigger).toContainText('Margaret Hamilton');
    await expect(trigger).toBeFocused();

    // Escape closes the list and leaves the dialog open.
    await page.keyboard.press('ArrowDown');
    await expect(listbox).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(listbox).toBeHidden();
    await expect(dialog).toBeVisible();
    await expect(trigger).toBeFocused();
});

test('searches and saves the chosen record', async ({ page }) => {
    const dialog = page.getByRole('dialog', { name: /New Projects/ });
    await dialog.getByRole('button', { name: 'Owner', exact: true }).click();
    await dialog.getByRole('combobox', { name: 'Search Owner' }).fill('grace');
    const options = dialog.getByRole('listbox', { name: 'Owner' }).getByRole('option');
    await expect(options.filter({ hasText: 'Grace Hopper' })).toBeVisible();
    await expect(options.filter({ hasText: 'Alan Turing' })).toHaveCount(0);
    await options.filter({ hasText: 'Grace Hopper' }).click();

    await dialog.getByLabel('Name').fill('UNIVAC I');
    await dialog.getByLabel('Budget').fill('1000');
    await dialog.getByLabel('Status').selectOption('planned');
    await dialog.getByRole('button', { name: 'Create' }).click();
    await expect(dialog).toBeHidden();

    // Grace Hopper is owner 3.
    await expect(page.getByRole('row').filter({ hasText: 'UNIVAC I' }).getByRole('cell').nth(4)).toHaveText('3');
});
