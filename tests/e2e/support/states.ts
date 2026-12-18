import type { Page } from '@playwright/test';
import { expect, open } from './fixtures';

/**
 * Every page, and every open state on it, that the accessibility, layout and screenshot checks look at. `open`
 * leaves the page in that state; `scope` is the part that state added, which the checks focus on.
 */
export interface PageState {
    name: string;
    path: string;
    open?: (page: Page) => Promise<void>;
    scope?: string;
}

const newProject = async (page: Page) => {
    await page.getByRole('button', { name: 'New', exact: true }).click();
    await expect(page.getByRole('dialog', { name: /New Projects/ })).toBeVisible();
};

export const states: PageState[] = [
    { name: 'home', path: '/' },
    { name: 'table', path: '/table' },
    {
        name: 'table, modal open',
        path: '/table',
        open: newProject,
        scope: '[role="dialog"]',
    },
    {
        name: 'table, lookup dropdown open',
        path: '/table',
        open: async (page) => {
            await newProject(page);
            const dialog = page.getByRole('dialog', { name: /New Projects/ });
            await dialog.getByRole('button', { name: 'Owner', exact: true }).click();
            await expect(dialog.getByRole('option', { name: 'Ada Lovelace' })).toBeVisible();
        },
        scope: '[role="dialog"]',
    },
    {
        name: 'table, row edit open',
        path: '/table',
        open: async (page) => {
            const row = page.getByRole('row').filter({ hasText: 'Apollo guidance' });
            await row.getByText('Apollo guidance').click();
            await expect(row.getByRole('button', { name: 'Save row' })).toBeVisible();
        },
    },
    {
        name: 'table, columns menu open',
        path: '/table',
        open: async (page) => {
            await page.getByRole('button', { name: 'Columns' }).click();
            await expect(page.getByRole('button', { name: 'Reset columns' })).toBeVisible();
        },
    },
    { name: 'slide-over table', path: '/table/slide-over' },
    {
        name: 'slide-over open',
        path: '/table/slide-over',
        open: async (page) => {
            await page.getByRole('button', { name: 'New', exact: true }).click();
            await expect(page.getByRole('dialog', { name: /New Projects/ })).toBeVisible();
        },
        scope: '[role="dialog"]',
    },
    { name: 'form', path: '/form' },
    { name: 'form suffixes', path: '/form/suffix' },
    { name: 'dashboard', path: '/dashboard' },
    { name: 'toasts', path: '/toasts' },
    {
        name: 'toast shown',
        path: '/toasts',
        open: async (page) => {
            await page.getByRole('button', { name: 'Show success toast' }).click();
            await expect(page.getByRole('alert')).toBeVisible();
        },
        scope: '.arch-toast-container',
    },
];

export async function enter(page: Page, state: PageState): Promise<void> {
    await open(page, state.path);
    await state.open?.(page);
    await waitForAnimations(page);
}

/** Checks read colours and boxes, so let enter transitions (fades, slides) start and finish first. */
export async function waitForAnimations(page: Page): Promise<void> {
    await page.evaluate(async () => {
        const frame = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        for (let round = 0; round < 10; round++) {
            await frame();
            // Spinners loop for ever; only animations that end are waited for.
            const running = document.getAnimations().filter((animation) => animation.playState === 'running' && animation.effect?.getTiming().iterations !== Infinity);
            if (running.length === 0) return;
            await Promise.all(running.map((animation) => animation.finished.catch(() => undefined)));
        }
    });
}
