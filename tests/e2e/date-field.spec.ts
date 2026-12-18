import { afterLivewire, expect, open, test } from './support/fixtures';

/*
 * A date field keeps its own input on every device: on phones flatpickr would otherwise swap in a native date input
 * with tabindex="1", no label and no description, which Livewire then removed on the next re-render.
 */

test('the date field is labelled, described and stays a date picker after a failed save', async ({ page }) => {
    await open(page, '/form/suffix');
    const due = page.getByRole('textbox', { name: 'Due' });

    await expect(due).toHaveCount(1);
    await expect(page.locator('input.flatpickr-mobile')).toHaveCount(0);
    await expect(page.locator('[tabindex]:not([tabindex="0"]):not([tabindex="-1"])')).toHaveCount(0);
    await expect(due).toHaveAttribute('aria-describedby', 'field-due-suffix field-due-hint');
    await expect(due).toHaveAttribute('aria-required', 'true');

    // Saving with the field empty re-renders the form with an error.
    await afterLivewire(page, () => page.getByRole('button', { name: 'Save' }).click());
    await expect(due).toHaveAttribute('aria-invalid', 'true');
    await expect(due).toHaveAttribute('aria-describedby', 'field-due-suffix field-due-hint field-due-error');

    // The re-rendered field still opens the calendar, and the day picked reaches the server.
    await due.click();
    const calendar = page.locator('.flatpickr-calendar.open');
    await expect(calendar).toBeVisible();
    await afterLivewire(page, () => calendar.locator('.flatpickr-day:not(.prevMonthDay):not(.nextMonthDay)').first().click());
    await expect(due).toHaveValue(/^01\/\d{2}\/\d{4}$/);
    await afterLivewire(page, () => page.getByRole('button', { name: 'Save' }).click());
    await expect(page.locator('#field-due-error')).toHaveCount(0);
});
