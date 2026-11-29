/*
 * Ported from xormania/uxor tests/e2e/demo-app.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), with
 * the same assertions. Changes:
 * - paths: the source's /demo paths are at the root, and routes come from ./routes, a static list (the source's
 *   ./inventory runs a console command of UXor's test host on import);
 * - the two Showcase checks (source lines 187 and 209) assert where the link goes, the matching page of UXor's public
 *   site, instead of following it: the page guard blocks every request that leaves the app;
 * - the favicon check (source line 485) covers the app's pages: the source also fetched a recipe preview of UXor's test
 *   host, which the app does not have (not ported);
 * - the only additions: a test that would otherwise first fail on a missing page at the test's time limit first
 *   asserts that the page it opens answers 200, so it fails there at once; and at 320 px, /not-found first asserts the
 *   app's own heading, "Page not found", since Symfony's error page also answers 404 with a heading that fits.
 */
import type { Page } from '@playwright/test';
import { test, expect, expectA11y, collectAutocompleteAssetRequests, controllersConnected, turboVisitDone, markDocument, type CancelledRequest } from './fixtures';
import { observeTurbo, turboOperation } from './transitions';
import { demoRoutePaths, showcase } from './routes';

test('the forgot-password block confirms without telling whether the account exists', async ({ page }) => {
    expect((await page.goto('/forgot-password'))?.status(), 'the page answers').toBe(200);
    await page.getByRole('textbox', { name: 'Email' }).fill('nobody@example.com');
    await page.getByRole('button', { name: 'Send the reset link' }).click();
    await expect(page.getByText('If an account exists for that email address')).toBeVisible();
});

test('the settings layout marks the current section and the profile block saves', async ({ page }) => {
    await page.goto('/settings/profile');
    await expect(page.getByRole('navigation', { name: 'Settings' }).getByRole('link', { name: 'Profile' })).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('treeitem', { name: 'Profile' })).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('treeitem', { name: 'Settings' })).toHaveAttribute('aria-expanded', 'true');
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByRole('region', { name: 'Notifications' }).getByText('Profile saved.')).toBeVisible();
});

// the drawer's own behavior (Escape, the backdrop, the focus given back, a link closing it, Back): lab.mobile-nav
test('on a phone the drawer holds the sidebar navigation, then the navbar menu', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    expect((await page.goto('/settings/profile'))?.status(), 'the page answers').toBe(200);
    await expect(page.locator('#sidebar')).toBeHidden();
    await expect(page.getByRole('navigation', { name: 'Site' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Open menu' }).click();
    const drawer = page.getByRole('dialog', { name: 'Main' });
    // the sidebar's navigation, the same tree and brand, focused on the current page
    await expect(drawer.getByRole('link', { name: 'xor' })).toBeVisible();
    const nav = drawer.getByRole('navigation', { name: 'Main' }).getByRole('tree', { name: 'xor' });
    await expect(nav.getByRole('treeitem', { name: 'Profile' })).toBeFocused();
    await expect(nav.getByRole('treeitem', { name: 'Settings' })).toHaveAttribute('aria-expanded', 'true');
    const account = drawer.getByRole('button', { name: 'Account' });
    await account.click();
    await expect(account).toHaveAttribute('aria-expanded', 'true');
    await expect(drawer.getByRole('link', { name: 'Profile' })).toHaveAttribute('aria-current', 'page');
    await drawer.getByRole('button', { name: 'Showcase' }).click();
    await expect(account).toHaveAttribute('aria-expanded', 'false');
    // the link leaves the app for UXor's public site, which the page guard blocks: its target is checked instead
    const forms = drawer.getByRole('link', { name: 'Forms' });
    await expect(forms).toBeVisible();
    await expect(forms).toHaveAttribute('href', showcase.forms);
});

test('the not-found block answers 404 and passes axe', async ({ page, allowHttpError }) => {
    allowHttpError(/\/not-found$/, 404);
    const response = await page.goto('/not-found');
    expect(response?.status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Page not found' })).toBeVisible();
    await expectA11y(page, { impact: 'serious' });
});

test('every layout keeps the same toast region: a toast closed on another layout does not come back on Back', async ({ page }) => {
    expect((await page.goto('/settings/profile'))?.status(), 'the page answers').toBe(200);
    await page.getByRole('button', { name: 'Save changes' }).click();
    const region = page.getByRole('region', { name: 'Notifications' });
    await expect(region.getByText('Profile saved.')).toBeVisible();

    // the toast dismisses itself 5 s after it appears, and a slow visit used that up before the check below (WebKit in
    // CI): hovered, it is paused, so the keyboard opens the branch and follows the link while the pointer stays on it.
    // The visit moves the region, so the toast connects again on the blank page and counts down its time left from there
    await region.locator('[data-controller="toast"]', { hasText: 'Profile saved.' }).hover();
    const main = page.getByRole('navigation', { name: 'Main' });
    const pages = main.getByRole('treeitem', { name: 'Pages' });
    await pages.press('Enter');
    await expect(pages).toHaveAttribute('aria-expanded', 'true');
    await main.getByRole('treeitem', { name: 'Blank page' }).press('Enter');
    await expect(page.getByRole('heading', { level: 1, name: 'A blank page' })).toBeVisible();
    await expect(region.getByText('Profile saved.')).toBeVisible();
    await region.getByRole('button', { name: 'Close' }).click();
    await expect(region.getByText('Profile saved.')).toHaveCount(0);

    await page.goBack();
    await expect(page.getByRole('heading', { level: 1, name: 'Settings' })).toBeVisible();
    await expect(page.getByText('Profile saved.')).toHaveCount(0);
});

type MainWithEntrance = HTMLElement & { observedEntrance?: string[] };

async function observePageEntrance(page: Page) {
    await page.addInitScript(() => {
        document.addEventListener('transitionrun', ({ target, propertyName }) => {
            if (!(target instanceof HTMLElement) || !['opacity', 'translate'].includes(propertyName)) return;
            if (target.matches('main')) {
                // A property on the element keeps Turbo's cached clone from inheriting an earlier event.
                ((target as MainWithEntrance).observedEntrance ??= []).push(propertyName);
            } else if (target.matches('html, body, #sidebar, header[data-controller~="navbar"]')) {
                document.documentElement.dataset.shellTransition = propertyName;
            }
        });
    });
}

async function expectPageEntrance(page: Page, properties: string[]) {
    const main = page.locator('main');
    // Give a newly inserted main a render opportunity before checking that no transition started.
    await main.evaluate(() => new Promise<void>((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve()))));
    await expect.poll(() => main.evaluate((el: MainWithEntrance) => (el.observedEntrance ?? []).slice().sort())).toEqual(properties);
    await expect(main).toHaveCSS('pointer-events', 'auto');
    await expect(page.locator('html')).not.toHaveAttribute('data-shell-transition');
}

test('a cached settings preview stays still and the fresh response enters', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await observePageEntrance(page);
    expect((await page.goto('/settings/profile'))?.status(), 'the page answers').toBe(200);
    await expectPageEntrance(page, ['opacity', 'translate']);
    const settings = page.getByRole('navigation', { name: 'Settings' });
    await turboOperation(page, { url: '/settings/notifications' }, () => settings.getByRole('link', { name: 'Notifications' }).press('Enter'));

    let release!: () => void;
    const gate = new Promise<void>((resolve) => { release = resolve; });
    await page.route('**/settings/profile', async (route) => {
        await gate;
        await route.continue();
    }, { times: 1 });

    const loaded = await observeTurbo(page, { url: '/settings/profile' });
    try {
        await settings.getByRole('link', { name: 'Profile' }).press('Enter');
        await expect(page.locator('html')).toHaveAttribute('data-turbo-preview');
        await expectPageEntrance(page, []);
    } finally {
        release();
    }
    await loaded.done();
    await expectPageEntrance(page, ['opacity', 'translate']);
});

// The layouts mark the importmap `data-turbo-track="reload"` (UX Turbo's bundle sets the same default; the layout's
// value wins): Turbo loads a page in full when its tracked elements differ from the current page's, so a page from a
// new deploy never runs beside the old scripts
test('a page whose tracked importmap changed between two visits, as after a deploy, is loaded in full', async ({ page }) => {
    expect((await page.goto('/settings/profile'))?.status(), 'the page answers').toBe(200);
    const settings = page.getByRole('navigation', { name: 'Settings' });
    const sameDocument = await markDocument(page);

    // the same assets: Turbo renders the next page in the same document
    await turboOperation(page, { url: '/settings/notifications' }, () => settings.getByRole('link', { name: 'Notifications' }).click());
    await sameDocument.expectKept();

    // the billing page names another URL for the app's entrypoint (a new digest after a deploy), a URL that loads
    await page.route('**/settings/billing', async (route) => {
        // uncompressed: Firefox accepts zstd, which Playwright does not decode
        const response = await route.fetch({ headers: { ...route.request().headers(), 'accept-encoding': 'identity' } });
        const body = (await response.text()).replace(/("app": "[^"?]+)"/, '$1?deploy=2"');
        await route.fulfill({ response, body });
    });
    await settings.getByRole('link', { name: 'Billing' }).click();

    await expect(page).toHaveURL(/\/settings\/billing$/);
    await sameDocument.expectReplaced();
    // the new document, as it parses, carries the new importmap
    await expect.poll(() => page.evaluate(() => document.querySelector('script[type="importmap"]')?.textContent ?? '')).toContain('?deploy=2');
    await expect(settings.getByRole('link', { name: 'Billing' })).toHaveAttribute('aria-current', 'page');
    await turboVisitDone(page);
});

// Every application route also fits the narrowest phone.
test.describe('at 320px', () => {
    test.use({ viewport: { width: 320, height: 640 } });

    for (const path of demoRoutePaths) {
        test(`${path} does not scroll sideways and shows no Markdown source`, async ({ page, allowHttpError }) => {
            allowHttpError(/\/not-found$/, 404); // the error page answers 404 on purpose
            await page.goto(path);
            if (path === '/not-found') {
                // Symfony's own 404 page has a heading that fits too: only the app's page names itself
                await expect(page.getByRole('heading', { level: 1, name: 'Page not found' })).toBeVisible();
            }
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
