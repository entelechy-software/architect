import type { Page } from '@playwright/test';
import { expect, open, test } from './support/fixtures';

/* The access form's dual list box: Add selected, Remove selected, Add all shown and Remove all shown. */

const field = (page: Page) => page.getByRole('group', { name: 'Permissions' });
const pane = (page: Page, name: 'Available' | 'Granted') => field(page).getByRole('listbox', { name });
const names = async (page: Page, name: 'Available' | 'Granted') =>
    (await pane(page, name).getByRole('option').allInnerTexts()).map((text) => text.trim());

test.beforeEach(async ({ page }) => {
    await open(page, '/form');
});

test('adds and removes the highlighted options', async ({ page }) => {
    expect(await names(page, 'Granted')).toEqual(['Read projects']);

    await pane(page, 'Available').getByRole('option', { name: 'Create projects' }).click();
    await pane(page, 'Available').getByRole('option', { name: 'Export reports' }).click();
    await field(page).getByRole('button', { name: 'Add selected' }).click();
    expect(await names(page, 'Granted')).toEqual(['Read projects', 'Create projects', 'Export reports']);
    expect(await names(page, 'Available')).toEqual(['Edit projects', 'Remove projects']);

    await pane(page, 'Granted').getByRole('option', { name: 'Read projects' }).click();
    await field(page).getByRole('button', { name: 'Remove selected' }).click();
    expect(await names(page, 'Granted')).toEqual(['Create projects', 'Export reports']);
    await expect(field(page).getByRole('status')).toHaveText('1 removed');
});

test('adds all and removes all', async ({ page }) => {
    await field(page).getByRole('button', { name: 'Add all shown' }).click();
    expect(await names(page, 'Available')).toEqual([]);
    expect(await names(page, 'Granted')).toHaveLength(5);
    await expect(field(page).getByRole('button', { name: 'Add all shown' })).toBeDisabled();

    await field(page).getByRole('button', { name: 'Remove all shown' }).click();
    expect(await names(page, 'Granted')).toEqual([]);
    expect(await names(page, 'Available')).toHaveLength(5);
    await expect(field(page).getByRole('button', { name: 'Remove all shown' })).toBeDisabled();
});

test('moves options with the keyboard and saves the choice', async ({ page }) => {
    const available = pane(page, 'Available');
    await available.focus();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    expect(await names(page, 'Granted')).toEqual(['Read projects', 'Create projects']);

    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText(/saved/i)).toBeVisible();
});
