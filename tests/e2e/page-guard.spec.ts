/*
 * The page guard's own check (A-TST3; T6 of the work order's test-first map): a deliberately broken asset URL fails a
 * test. The guard is guardPage() in ./fixtures, kept whole from the source; every test runs it. Here it runs on a page
 * of its own, so its verdict can be read: the page's stylesheet is planted at a URL that answers 404, and the guard
 * must report it, while the same page with every asset in place passes. errorsOf() is the source's, from xormania/uxor
 * tests/e2e/smoke.spec.ts ("the page guard") at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0).
 */
import { test, expect, guardPage } from './fixtures';

const errorsOf = (guard: Awaited<ReturnType<typeof guardPage>>) => {
    try {
        guard.check();
        return '';
    } catch (error) {
        return String(error);
    }
};

const stylesheet = /\/assets\/styles\/app-[^/]+\.css$/;

test('a page whose stylesheet URL answers 404 fails the page guard', async ({ context, baseURL }) => {
    const page = await context.newPage();
    const guard = await guardPage(page, baseURL);
    await page.route(stylesheet, (route) => route.fulfill({ status: 404, body: 'Not Found' }));
    expect((await page.goto('/blank'))?.status(), 'the page itself answers').toBe(200);
    expect(errorsOf(guard)).toMatch(/http 404: \S+\/assets\/styles\/app-[^/\s]+\.css/);
    await page.close();
});

test('the same page with every asset in place passes the page guard', async ({ context, baseURL }) => {
    const page = await context.newPage();
    const guard = await guardPage(page, baseURL);
    const styles: number[] = [];
    page.on('response', (response) => {
        if (stylesheet.test(new URL(response.url()).pathname)) styles.push(response.status());
    });
    expect((await page.goto('/blank'))?.status(), 'the page itself answers').toBe(200);
    await expect.poll(() => styles, { message: 'the stylesheet answered once, with 200' }).toEqual([200]);
    expect(errorsOf(guard)).toBe('');
    await page.close();
});
