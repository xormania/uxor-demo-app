/*
 * Ported from xormania/uxor tests/e2e/theme-toggle.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0),
 * the app's block (source line 121, three cases) and the toggle locator it uses (line 13), with the same assertions;
 * the source's /demo paths are at the root. The source's other cases are of UXor's test host pages.
 */
import type { Page } from '@playwright/test';
import { test, expect } from './fixtures';

const toggle = (page: Page) => page.getByRole('button', { name: 'Toggle dark mode' });

test.describe('a switch', { tag: '@demo-app' }, () => {
    test.use({ colorScheme: 'light' });

    // colors change at once: a transition meant for hover (table rows) must not fade the page into the new theme
    for (const cause of ['the toggle', 'the system'] as const) {
        test(`by ${cause} runs no color transition`, async ({ page }) => {
            await page.goto('/');
            await expect(page.locator('tbody tr').first()).toBeVisible();
            // the transitions running in the frame the class changes in (they exist once styles are computed)
            await page.evaluate(() => {
                (window as any).__transitions = new Promise((resolve) =>
                    new MutationObserver((_, observer) => {
                        observer.disconnect();
                        getComputedStyle(document.body).color;
                        resolve(
                            document
                                .getAnimations()
                                .filter((animation) => animation instanceof CSSTransition)
                                .map((animation) => `${(animation.effect as KeyframeEffect).target?.nodeName} ${(animation as CSSTransition).transitionProperty}`),
                        );
                    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] }),
                );
            });
            if ('the toggle' === cause) {
                await toggle(page).click();
            } else {
                await page.emulateMedia({ colorScheme: 'dark' });
            }
            await expect(page.locator('html')).toHaveClass(/\bdark\b/);
            expect(await page.evaluate(() => (window as any).__transitions)).toEqual([]);
        });
    }

    test('leaves a transition already running to finish on its own', async ({ page }) => {
        await page.goto('/');
        await expect(page.getByRole('button', { name: 'Collapse sidebar' })).toBeVisible();
        // the sidebar starts collapsing (a 200 ms width transition), then the theme switches in the same task
        const running = await page.evaluate(() => {
            document.querySelector<HTMLElement>('[data-action~="sidebar#toggle"]')!.click();
            getComputedStyle(document.body).width;
            document.querySelector<HTMLElement>('[data-controller~="theme-toggle"]')!.click();

            return document
                .getAnimations()
                .filter((animation) => animation instanceof CSSTransition && 'width' === animation.transitionProperty)
                .map((animation) => animation.playState);
        });
        expect(running).toEqual(['running']);
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);
    });
});
