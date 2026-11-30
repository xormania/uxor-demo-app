/*
 * The app's browser tests, run as the UXor suite they are ported from runs its `demo-app` project
 * (xormania/uxor playwright.config.ts at tag 0.3.5, fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0):
 * - the browser is the pinned image mcr.microsoft.com/playwright:v1.58.2-noble@sha256:6446946a…, reached through
 *   PW_BROWSER_WS_ENDPOINT; the app's host and port, and nothing else of this machine, reach the browser through
 *   this process (exposeNetwork), so that no request of a test can land on another server here;
 * - screenshots are compared with the committed baselines at Playwright's default tolerance, and never written;
 * - Chromium only, with the source's desktop device at project level.
 * The app answers at APP_URL, written with its port (https://localhost:443 for Compose's default ports: the runtime
 * behind Caddy's local certificate authority, whose certificate the browser image does not trust), served without the
 * web profiler toolbar. The tests refuse an APP_URL without its port.
 */
import { defineConfig, devices } from '@playwright/test';

const isCI = !!process.env.CI;
const wsEndpoint = process.env.PW_BROWSER_WS_ENDPOINT;
if (!wsEndpoint) {
    // no comparison may silently run in a browser of this machine
    throw new Error('PW_BROWSER_WS_ENDPOINT is not set: start a browser server from the pinned image named above.');
}

// The app's address, and the only host and port of this machine the browser can reach. APP_URL has no default: without
// it, or without its port, the tests refuse to run and say what to set (tests/e2e/fixtures.ts), and nothing is exposed.
const appURL = process.env.APP_URL;
const app = appURL && URL.canParse(appURL) ? new URL(appURL) : undefined;
const appHostAndPort = app ? `${app.hostname}:${app.port || ('https:' === app.protocol ? '443' : '80')}` : undefined;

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
        baseURL: appURL,
        // Caddy's local certificate authority signs https://localhost (the source's setting for its Caddy address)
        ignoreHTTPSErrors: true,
        connectOptions: { wsEndpoint, ...(appHostAndPort ? { exposeNetwork: appHostAndPort } : {}) },
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});
