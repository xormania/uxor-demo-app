/*
 * Ported from xormania/uxor tests/e2e/a11y.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), the
 * app's cases (source lines 10-20), with the same assertions: every app route but the 404 page, which demo-app.spec.ts
 * checks with axe. The source's list also held UXor's test host pages (/forms, the lab scenarios and the README
 * previews) and their preview-only checks; the app has none of those pages.
 */
import { test, expect, expectA11y, controllersConnected } from './fixtures';
import { demoRoutePaths } from './routes';

// The app's pages.
const pages = demoRoutePaths.filter((path) => path !== '/not-found'); // demo-app.spec.ts checks the 404 page with axe

// independent pages: run them in parallel
test.describe.configure({ mode: 'parallel' });

for (const path of pages) {
    test(`a11y ${path}`, async ({ page }) => {
        const response = await page.goto(path);
        expect(response?.status()).toBe(200);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        // the widgets mounted: the scan reads what their controllers render (a dropzone's preview list, a picker's
        // input), not the server's markup before them
        await controllersConnected(page);
        await expectA11y(page, { impact: 'serious' });
    });
}
