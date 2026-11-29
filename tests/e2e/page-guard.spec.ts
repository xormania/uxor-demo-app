/*
 * The page guard's own check: a deliberately broken asset URL fails a test. The guard is guardPage() in
 * ./fixtures, kept whole from the source; every test runs it. Here it runs on a page of its own, so its verdict can be
 * read: the page's stylesheet is planted at a URL that answers 404, and the guard must report it, while the same page
 * with every asset in place passes. errorsOf() is the source's, from xormania/uxor
 * tests/e2e/smoke.spec.ts ("the page guard") at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0). The third case
 * is the app's own: a redirect from the app to another server of this machine fails the guard at once.
 */
import { createServer } from 'node:http';
import type { AddressInfo } from 'node:net';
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

test('a redirect to another server of this machine fails the page guard at once', async ({ context, baseURL }) => {
    // another server of this machine, on a port of its own, that records whatever reaches it
    const reached: string[] = [];
    const elsewhere = createServer((request, response) => {
        reached.push(request.url ?? '');
        response.end('another server');
    });
    await new Promise<void>((resolve) => elsewhere.listen(0, '127.0.0.1', () => resolve()));
    const address = `http://127.0.0.1:${(elsewhere.address() as AddressInfo).port}/landed`;
    try {
        const page = await context.newPage();
        // the guard's answer is recorded here instead of failing this test, so that its verdict can be read
        const answers: string[] = [];
        const guard = await guardPage(page, baseURL, (message) => answers.push(message));
        // the app answers with a redirect there, as a port of it once did to another app of the same machine
        await page.route(`${baseURL}/redirect-probe`, (route) =>
            route.fulfill({ status: 308, headers: { location: address } }),
        );
        const navigation = await page.goto('/redirect-probe').then(
            () => 'the page loaded',
            () => 'the navigation stopped',
        );
        const left = `left the app for ${address}, redirected from ${baseURL}/redirect-probe`;
        expect(answers, 'the guard fails the test at once, naming the address').toEqual([left]);
        expect(navigation, 'and stops the page there').toBe('the navigation stopped');
        expect(page.isClosed()).toBe(true);
        expect(errorsOf(guard)).toContain(left);
        // and the browser cannot reach that server at all, not even from a page without the guard: its network is the
        // app's host and port alone (playwright.config.ts)
        const unguarded = await context.newPage();
        const direct = await unguarded.goto(address).then(() => 'reached', () => 'refused');
        expect({ direct, reached }, 'requests that reached the other server').toEqual({
            direct: 'refused',
            reached: [],
        });
    } finally {
        elsewhere.closeAllConnections();
        await new Promise((resolve) => elsewhere.close(resolve));
    }
});
