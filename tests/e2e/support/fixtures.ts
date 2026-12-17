import { test as base, expect, type Page } from '@playwright/test';

/**
 * Every test fails if the page throws or logs a console error: a broken Alpine expression only ever shows up there.
 * Known errors can be allowed per test with `allowConsoleErrors`.
 */
type Fixtures = {
    allowConsoleErrors: RegExp[];
    consoleErrors: string[];
};

export const test = base.extend<Fixtures>({
    allowConsoleErrors: [[], { option: true }],

    consoleErrors: [
        async ({ page, allowConsoleErrors }, use, testInfo) => {
            const errors: string[] = [];
            const allowed = (text: string) => allowConsoleErrors.some((pattern) => pattern.test(text));

            page.on('pageerror', (error) => {
                if (!allowed(error.message)) errors.push(`pageerror: ${error.message}`);
            });
            page.on('console', (message) => {
                if (message.type() !== 'error') return;
                const text = message.text();
                // The workbench has no favicon; the browser asks for one on every page.
                if (/Failed to load resource/.test(text) && /favicon/.test(message.location().url)) return;
                if (!allowed(text)) errors.push(`console: ${text}`);
            });

            await use(errors);

            if (testInfo.status === testInfo.expectedStatus) {
                expect(errors, 'the page logged errors').toEqual([]);
            }
        },
        { auto: true },
    ],
});

export { expect };

/** Opens a workbench page and waits until Livewire and Alpine have started. */
export async function open(page: Page, path: string): Promise<void> {
    await page.goto(path);
    await page.waitForFunction(() => {
        const w = window as unknown as { Livewire?: { all?: () => unknown[] }; Alpine?: unknown };
        return w.Alpine !== undefined && w.Livewire !== undefined;
    });
    await page.waitForLoadState('networkidle');
}

/** Waits for Livewire requests in flight to finish. */
export async function settle(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
}

/** Runs an action and waits for the Livewire update it sends to be answered. */
export async function afterLivewire(page: Page, action: () => Promise<unknown>): Promise<void> {
    const answered = page.waitForResponse((response) => response.request().method() === 'POST' && /\/livewire[^/]*\/update/.test(response.url()));
    await action();
    expect((await answered).ok(), 'the Livewire update succeeded').toBe(true);
}

/** Puts the seeded rows back. */
export async function resetData(page: Page): Promise<void> {
    const response = await page.request.post('/_workbench/reset');
    expect(response.status()).toBe(204);
}

export function isMobile(page: Page): boolean {
    return (page.viewportSize()?.width ?? 1280) < 768;
}
