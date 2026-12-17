import { defineConfig, devices } from '@playwright/test';

/*
 * Browser tests for the Alpine and Livewire behaviour that PHPUnit cannot reach. They drive the Testbench workbench
 * host app (workbench/), served by `vendor/bin/testbench serve` on a fresh, seeded SQLite database.
 *
 * Every test runs at a desktop and a mobile viewport, in the light and the dark theme. The workbench layout picks
 * its theme from `prefers-color-scheme`, which each project sets with `colorScheme`.
 */
const port = Number(process.env.E2E_PORT ?? 8765);
const baseURL = `http://127.0.0.1:${port}`;

const viewports = {
    desktop: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 800 } },
    mobile: devices['Pixel 7'],
};

export default defineConfig({
    testDir: './tests/e2e',
    // One server and one SQLite file: tests that change rows reset them, so they run one at a time.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : [['list'], ['html', { open: 'never' }]],
    // Baselines are for Linux only and are made in CI; see tests/e2e/visual.spec.ts.
    snapshotPathTemplate: '{testDir}/__screenshots__/{projectName}/{testFilePath}/{arg}{ext}',
    expect: {
        timeout: 10_000,
        toHaveScreenshot: { maxDiffPixelRatio: 0.01, animations: 'disabled', caret: 'hide' },
    },
    use: {
        baseURL,
        actionTimeout: 10_000,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        timezoneId: 'UTC',
        locale: 'en-GB',
    },
    projects: (['desktop', 'mobile'] as const).flatMap((size) =>
        (['light', 'dark'] as const).map((theme) => ({
            name: `${size}-${theme}`,
            use: { ...viewports[size], browserName: 'chromium' as const, colorScheme: theme },
        })),
    ),
    webServer: {
        command: `php vendor/bin/testbench workbench:build && php vendor/bin/testbench serve --host=127.0.0.1 --port=${port} --no-reload`,
        url: `${baseURL}/`,
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
