/*
 * Ported from xormania/uxor tests/e2e/lab.section-nav.spec.ts at tag 0.3.5
 * (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), the app's case (source line 321), with the same assertions; the
 * source's /demo paths are at the root. The source's other cases are of UXor's test host lab, which the app lacks.
 */
import { test, expect, turboVisitDone, markDocument } from './fixtures';

test('the demo\'s settings pages mark their section on the server and visit each other', { tag: '@demo-app' }, async ({ page }) => {
    await page.goto('/settings/profile');
    const settings = page.getByRole('navigation', { name: 'Settings' });
    const sameDocument = await markDocument(page);
    await expect(settings.getByRole('link', { name: 'Profile' })).toHaveAttribute('aria-current', 'page');
    for (const [name, heading] of [['Notifications', 'Notifications'], ['Billing', 'Billing']]) {
        await settings.getByRole('link', { name }).click();
        await expect(page.getByRole('heading', { level: 2, name: heading })).toBeVisible();
        await turboVisitDone(page);
        await expect(settings.locator('[aria-current="page"]')).toHaveText([name]);
    }
    await page.goBack();
    await turboVisitDone(page);
    await expect(settings.locator('[aria-current="page"]')).toHaveText(['Notifications']);
    await sameDocument.expectKept();

    // the notification preferences save through Turbo (303)
    await page.getByRole('checkbox', { name: 'Product news' }).check();
    await page.getByRole('button', { name: 'Save preferences' }).click();
    await expect(page.getByRole('region', { name: 'Notifications' }).getByText('Preferences saved.')).toBeVisible();
    await expect(settings.locator('[aria-current="page"]')).toHaveText(['Notifications']);
});
