/*
 * Ported from xormania/uxor tests/e2e/demo-app.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), with
 * the same assertions (A-TST1). Changes:
 * - paths: the source's /demo paths at the root (DA2), and routes from ./routes, a static list (the source's
 *   ./inventory runs a console command of UXor's test host on import);
 * - the two Showcase checks (source lines 187 and 209) assert where the link goes, the matching page of UXor's public
 *   site, instead of following it: the page guard blocks every request that leaves the app (A-TST3);
 * - the favicon check (source line 485) covers the app's pages: the source also fetched a recipe preview of UXor's test
 *   host, which the app does not have (not ported).
 */
import type { Page } from '@playwright/test';
import { test, expect, expectA11y, collectAutocompleteAssetRequests, controllersConnected, turboVisitDone, markDocument, type CancelledRequest } from './fixtures';
import { observeTurbo, turboOperation } from './transitions';
import { demoRoutePaths, showcase } from './routes';

test('the forgot-password block confirms without telling whether the account exists', async ({ page }) => {
    await page.goto('/forgot-password');
    await page.getByRole('textbox', { name: 'Email' }).fill('nobody@example.com');
    await page.getByRole('button', { name: 'Send the reset link' }).click();
    await expect(page.getByText('If an account exists for that email address')).toBeVisible();
});

test('the not-found block answers 404 and passes axe', async ({ page, allowHttpError }) => {
    allowHttpError(/\/not-found$/, 404);
    const response = await page.goto('/not-found');
    expect(response?.status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Page not found' })).toBeVisible();
    await expectA11y(page, { impact: 'serious' });
});

// Every application route also fits the narrowest phone.
test.describe('at 320px', () => {
    test.use({ viewport: { width: 320, height: 640 } });

    for (const path of demoRoutePaths) {
        test(`${path} does not scroll sideways and shows no Markdown source`, async ({ page, allowHttpError }) => {
            allowHttpError(/\/not-found$/, 404); // the error page answers 404 on purpose
            await page.goto(path);
            const heading = page.getByRole('heading', { level: 1 }).first();
            await expect(heading).toBeVisible();
            const widths = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
            expect(widths.scroll).toBeLessThanOrEqual(widths.client);
            const box = await heading.evaluate((element) => ({ right: element.getBoundingClientRect().right, scroll: element.scrollWidth, client: element.clientWidth }));
            expect(box.right, 'the heading ends inside the page').toBeLessThanOrEqual(widths.client);
            expect(box.scroll, 'the heading wraps its text').toBeLessThanOrEqual(box.client);
            const text = await page.evaluate(() => {
                let rest = document.body.innerText;
                for (const code of document.querySelectorAll('pre, :not(pre) > code')) {
                    rest = rest.replace((code as HTMLElement).innerText, '');
                }
                return rest;
            });
            expect(text).not.toMatch(/\]\(https?:/);
            expect(text).not.toMatch(/`[^`\n]+`/);
        });
    }
});
