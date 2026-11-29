/*
 * The layouts and blocks as pages of the app, at desktop and phone width, compared with
 * screenshots/<page>-<viewport>.png beside this spec: the source's 18 reference baselines, unchanged (their SHA-256
 * digests are in screenshots/SHA256SUMS). Ported from xormania/uxor tests/e2e/examples/pages.spec.ts at tag 0.3.5
 * (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), with the same assertions; the pages come from ./routes, a static list.
 */
import { demoAppScreenshots, demoPages, viewports } from './routes';
import { expect, screenshotAnnotation, test } from './fixtures';

for (const [viewportName, viewport] of Object.entries(viewports)) {
    test.describe(viewportName, () => {
        test.use({ viewport, deviceScaleFactor: 1 });
        for (const [name, path] of Object.entries(demoPages)) {
            test.describe(name, () => {
                // the error page answers 404 on purpose
                test.use({ documentStatus: 'not-found' === name ? 404 : 200 });
                const screenshot = [...demoAppScreenshots, `${name}-${viewportName}.png`];
                test(`${name} ${viewportName}`, screenshotAnnotation(screenshot), async ({ page }) => {
                    // reduced motion, as for the examples (gotoExample): the dashboard's charts draw at once and the
                    // avatar holds still, so two consecutive screenshots match
                    await page.emulateMedia({ reducedMotion: 'reduce' });
                    await page.goto(path);
                    await expect(page).toHaveScreenshot(screenshot);
                });
            });
        }
    });
}
