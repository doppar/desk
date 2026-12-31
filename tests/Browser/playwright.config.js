import { defineConfig } from 'playwright/test';

export default defineConfig({
    testDir: './specs',
    outputDir: './results',
    fullyParallel: true,
    forbidOnly: Boolean(process.env.CI),
    retries: 0,
    workers: Number(process.env.DESK_WORKERS || 3),
    timeout: 30000,
    expect: { timeout: 7000 },
    reporter: process.env.CI ? [['github'], ['list']] : 'list',
    use: {
        channel: 'chrome',
        viewport: { width: 1360, height: 860 },
        locale: 'en-US',
        timezoneId: 'UTC',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
    },
});
