/*
 * Ported from xormania/uxor tests/e2e/lab.side-nav.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0),
 * the app's two cases (source lines 189 and 220), with the same assertions; the source's /demo paths are at the root.
 * The source's other cases are of UXor's test host lab, which the app lacks.
 */
import { test, expect, turboVisitDone } from './fixtures';

test('collapsing the demo\'s sidebar moves the Tab stop off a hidden current item to its shown branch', { tag: '@demo-app' }, async ({ page }) => {
    const html = await (await page.request.get('/settings/profile')).text();
    expect(html).toMatch(/aria-expanded="true" tabindex="-1"\s+data-side-nav-target="branch" data-side-nav-name="Settings"/); // `route` marks it on the server
    await page.goto('/settings/profile');
    const nav = page.getByRole('tree', { name: 'xor' });
    await expect(nav.getByRole('treeitem', { name: 'Profile' })).toHaveAttribute('tabindex', '0');

    await page.getByRole('button', { name: 'Collapse sidebar' }).click();
    await expect(nav.getByRole('treeitem', { name: 'Profile' })).toBeHidden();
    await expect(nav.getByRole('treeitem', { name: 'Settings' })).toHaveAttribute('tabindex', '0');
    await expect(nav.locator('[role="treeitem"][tabindex="0"]')).toHaveCount(1);
    await nav.getByRole('treeitem', { name: 'Settings' }).focus();
    await expect(nav.getByRole('treeitem', { name: 'Settings' })).toBeFocused();

    await page.getByRole('button', { name: 'Expand sidebar' }).click();
    await expect(nav.getByRole('treeitem', { name: 'Profile' })).toBeVisible();
    await expect(nav.locator('[role="treeitem"][tabindex="0"]')).toHaveCount(1);
});
