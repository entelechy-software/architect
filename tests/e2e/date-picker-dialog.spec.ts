import type { Page } from '@playwright/test';
import { expect, open, test } from './support/fixtures';

/*
 * A dialog opened with showModal() sits in the browser's top layer, above everything else whatever its z-index.
 * flatpickr appends its calendar to <body> by default, so inside a modal the calendar would open behind it.
 * architectDatePickerDialogOptions() appends it to the dialog instead and places it at the field.
 */

type Placement = { usable: boolean; gapBelow: number; gapAbove: number; dx: number; value: string; afterScrollGap?: number };

/** Opens a modal dialog with a scrolling body and a date field at `which` end, clicks the field and reports where the calendar landed. */
async function openCalendarInModal(page: Page, which: 'top' | 'bottom', dialogClass: string): Promise<Placement> {
    const input = page.locator(`dialog .e2e-${which}`);
    await page.evaluate(({ which, dialogClass }) => {
        const dialog = document.createElement('dialog');
        dialog.className = dialogClass;
        dialog.dataset.width = 'md';
        if (!dialogClass) dialog.style.width = '420px';
        dialog.innerHTML = '<div class="e2e-body" style="overflow-y:auto;max-height:70vh;padding:16px">'
            + '<input class="e2e-top arch-input" style="width:200px"><div style="height:900px"></div>'
            + '<input class="e2e-bottom arch-input" style="width:200px"></div>';
        document.body.appendChild(dialog);
        dialog.showModal();
        const field = dialog.querySelector<HTMLInputElement>(`.e2e-${which}`)!;
        field.scrollIntoView({ block: which === 'top' ? 'start' : 'end' });
        const w = window as unknown as { flatpickr: (el: Element, options: object) => unknown; architectDatePickerDialogOptions: (el: Element) => object };
        w.flatpickr(field, { ...w.architectDatePickerDialogOptions(field), dateFormat: 'd/m/Y' });
    }, { which, dialogClass });

    await input.click();
    const calendar = page.locator('dialog .flatpickr-calendar.open');
    await expect(calendar).toBeVisible();
    // Let the opening animation (a 20px slide) finish before measuring.
    await expect.poll(() => calendar.evaluate((el) => getComputedStyle(el).transform)).toMatch(/^(none|matrix\(1, 0, 0, 1, 0, 0\))$/);

    const measure = () => page.evaluate(() => {
        const el = document.querySelector('dialog .flatpickr-calendar.open')!;
        const field = (document.activeElement?.matches('dialog input') ? document.activeElement : document.querySelector('dialog input.active'))!;
        const c = el.getBoundingClientRect();
        const f = field.getBoundingClientRect();
        const hit = document.elementFromPoint(c.left + c.width / 2, c.top + c.height / 2);
        return { usable: el.contains(hit), gapBelow: Math.round(c.top - f.bottom), gapAbove: Math.round(f.top - c.bottom), dx: Math.round(c.left - f.left) };
    });
    const placement = await measure();

    let afterScrollGap: number | undefined;
    if (which === 'top') {
        await page.locator('dialog .e2e-body').evaluate((el) => { el.scrollTop += 40; });
        await expect.poll(async () => (await measure()).gapBelow).toBe(2);
        afterScrollGap = (await measure()).gapBelow;
    }

    await calendar.locator('.flatpickr-day:not(.prevMonthDay):not(.nextMonthDay)').first().click();
    return { ...placement, afterScrollGap, value: await input.inputValue() };
}

for (const dialogClass of ['arch-slide-over', '']) {
    test.describe(`date picker in a modal dialog${dialogClass ? ` (.${dialogClass})` : ''}`, () => {
        // On touch devices flatpickr hands over to the browser's native date input, so there is no calendar to place.
        test.skip(({ isMobile }) => isMobile, 'flatpickr uses the native date input on touch devices');

        test('opens in front of the dialog, under the field, and follows it as the dialog scrolls', async ({ page }) => {
            await open(page, '/form');
            const placement = await openCalendarInModal(page, 'top', dialogClass);
            expect(placement.usable, 'the calendar can be clicked').toBe(true);
            expect(placement.gapBelow).toBe(2);
            expect(placement.dx).toBe(0);
            expect(placement.afterScrollGap).toBe(2);
            expect(placement.value).toMatch(/^01\/\d{2}\/\d{4}$/);
        });

        test('opens above a field with no room below it', async ({ page }) => {
            await open(page, '/form');
            const placement = await openCalendarInModal(page, 'bottom', dialogClass);
            expect(placement.usable, 'the calendar can be clicked').toBe(true);
            expect(placement.gapAbove).toBe(2);
            expect(placement.dx).toBe(0);
            expect(placement.value).toMatch(/^01\/\d{2}\/\d{4}$/);
        });
    });
}
