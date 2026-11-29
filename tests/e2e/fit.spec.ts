/*
 * Ported from xormania/uxor tests/e2e/examples/fit.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0):
 * the dashboard row (source line 88) of the stat cards' check (lines 83-108), with the same assertions; the dashboard
 * is at the root. The source's other rows and cases are README previews of UXor's test host.
 */
import { expect, test } from './fixtures';

for (const width of [640, 768, 1024]) {
    test.describe(`${width}px wide`, () => {
        test.use({ viewport: { width, height: 900 } });

        for (const [where, url] of [
            ['the dashboard', '/'],
        ]) {
            test(`the stat cards of ${where} hold their values`, async ({ page }) => {
                await page.goto(url);
                const values = page.locator('p.tracking-tight.text-heading');
                await expect(values.first()).toBeVisible();

                const spilling = await values.evaluateAll((elements) =>
                    elements.filter((el) => el.scrollWidth > el.clientWidth || el.scrollWidth > el.parentElement!.clientWidth).map((el) => `${el.textContent?.trim()}: ${el.scrollWidth}px of text in ${el.clientWidth}px`),
                );
                expect(spilling, 'values wider than their card').toEqual([]);
                // a value too long for its card wraps (the guard of last resort): none of the kit's does at these widths
                const wrapped = await values.evaluateAll((elements) => elements.filter((el) => el.getClientRects().length > 0 && el.getBoundingClientRect().height > 1.6 * parseFloat(getComputedStyle(el).lineHeight)).map((el) => el.textContent?.trim()));
                expect(wrapped, 'values broken over two lines').toEqual([]);
            });
        }
    });
}
