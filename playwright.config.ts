/*
 * The app's browser tests, run as the UXor suite they are ported from runs its `demo-app` project
 * (xormania/uxor playwright.config.ts at tag 0.3.5, fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0):
 * - the browser is the pinned image mcr.microsoft.com/playwright:v1.58.2-noble@sha256:6446946a…, reached through
 *   PW_BROWSER_WS_ENDPOINT; requests to the app's loopback address go through this process (exposeNetwork);
 * - screenshots are compared with the committed baselines at Playwright's default tolerance, and never written;
 * - Chromium only, with the source's desktop device at project level.
 * The app answers at APP_URL (default https://localhost, the Compose runtime behind Caddy's local certificate
 * authority, whose certificate the browser image does not trust), served without the web profiler toolbar.
 */
import { defineConfig, devices } from '@playwright/test';

const isCI = !!process.env.CI;
const wsEndpoint = process.env.PW_BROWSER_WS_ENDPOINT;
if (!wsEndpoint) {
    // no comparison may silently run in a browser of this machine
    throw new Error('PW_BROWSER_WS_ENDPOINT is not set: start a browser server from the pinned image named above.');
}

export default defineConfig({
    testDir: './tests/e2e',
    forbidOnly: isCI,
    retries: isCI ? 1 : 0,
    fullyParallel: true,
    updateSnapshots: 'none',
    snapshotPathTemplate: '{testDir}/../../{arg}{ext}',
    reporter: isCI ? [['list'], ['html', { open: 'never' }]] : 'list',
    expect: {
        toHaveScreenshot: { animations: 'disabled', caret: 'hide' },
    },
    use: {
        baseURL: process.env.APP_URL ?? 'https://localhost',
        // Caddy's local certificate authority signs https://localhost (the source's setting for its Caddy address)
        ignoreHTTPSErrors: true,
        connectOptions: { wsEndpoint, exposeNetwork: '<loopback>' },
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});
