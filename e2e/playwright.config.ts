import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL ?? 'http://localhost:23430';

export default defineConfig({
    testDir: './specs',
    fullyParallel: false,
    workers: 1,
    timeout: 900_000,
    expect: {
        timeout: 300_000,
    },
    reporter: [['list']],
    outputDir: './.results',
    use: {
        baseURL,
        locale: 'en-US',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
        {
            name: 'firefox',
            use: { ...devices['Desktop Firefox'] },
        },
    ],
});
