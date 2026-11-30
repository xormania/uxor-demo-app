/*
 * Ported from xormania/uxor tests/e2e/csp.spec.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), the app's
 * four cases (source lines 54, 61, 72 and 91) and the helpers they use, with the same assertions; the source's /demo
 * paths are at the root here. The source's other cases are of UXor's test host (its lab, forms and preview pages),
 * which the app does not have. The only addition: a case that would otherwise first fail on a missing page at the
 * test's time limit first asserts that the page it opens answers 200, so it fails there at once.
 */
import type { APIResponse, Page, Response } from '@playwright/test';
import { test, expect, recordDarkAtFirstBody } from './fixtures';

/*
 * The app's browser hardening headers and its enforced Content Security Policy (src/EventListener/SecurityHeadersListener.php).
 * The fixtures fail every test on a policy violation, so the whole suite runs under this policy. Each page's headers,
 * policy and nonced markup are a PHPUnit test (tests/Security/SecurityHeadersTest.php); these tests check what only a
 * browser shows: fresh nonces per response, and what a blocked inline script or style would silently break (the theme
 * before the first paint, Turbo's progress bar, the Progress bars).
 */

type Policy = Map<string, string[]>;

function policyOf(response: Response | APIResponse | null): Policy {
    const header = response?.headers()['content-security-policy'] ?? '';

    return new Map(header.split(';').map((directive) => directive.trim().split(/\s+/)).filter(([name]) => name).map(([name, ...sources]) => [name, sources]));
}

function nonceOf(sources: string[] | undefined): string {
    const nonces = (sources ?? []).filter((source) => /^'nonce-[\w-]+'$/.test(source));
    expect(nonces, `one nonce in ${sources?.join(' ')}`).toHaveLength(1);

    return nonces[0].slice("'nonce-".length, -1);
}

async function gotoAndCheckPolicy(page: Page, path: string): Promise<{ script: string; style: string; policy: Policy }> {
    const response = await page.goto(path);
    expect(response?.status()).toBe(200);
    const headers = response!.headers();
    expect(headers['x-content-type-options']).toBe('nosniff');
    // not no-referrer: same-origin POSTs would send `Origin: null`, which the stateless CSRF check rejects
    expect(headers['referrer-policy']).toBe('same-origin');
    expect(headers['permissions-policy']).toContain('camera=()');
    expect(headers['content-security-policy-report-only']).toBeUndefined();

    const policy = policyOf(response);
    expect(policy.get('frame-ancestors')).toEqual(["'self'"]);
    expect(policy.get('object-src')).toEqual(["'none'"]);
    expect(policy.get('base-uri')).toEqual(["'none'"]);
    expect(policy.get('form-action')).toEqual(["'self'"]);
    const scriptSources = policy.get('script-src');
    expect(scriptSources).toHaveLength(2);
    expect(scriptSources).toContain("'strict-dynamic'");
    const styleSources = policy.get('style-src');
    expect(styleSources).toHaveLength(2);
    expect(styleSources).toContain("'self'");

    return { script: nonceOf(scriptSources), style: nonceOf(styleSources), policy };
}

test('every response gets its own nonces', { tag: '@demo-app' }, async ({ page }) => {
    const first = await gotoAndCheckPolicy(page, '/login');
    const second = await gotoAndCheckPolicy(page, '/login');
    expect(second.script).not.toEqual(first.script);
    expect(second.style).not.toEqual(first.style);
});

test.describe('system in dark mode', { tag: '@demo-app' }, () => {
    test.use({ colorScheme: 'dark' });

    test('the layout sets the theme before the first paint', async ({ page }) => {
        const darkAtFirstBody = await recordDarkAtFirstBody(page);
        // the auth layout has no theme toggle: only the inline script sets the theme
        await page.goto('/login');
        expect(await darkAtFirstBody()).toBe(true);
    });
});

test("Turbo's progress bar gets its style and the brand color", { tag: '@demo-app' }, async ({ page }) => {
    expect((await page.goto('/login'))?.status(), 'the page answers').toBe(200);
    await page.waitForFunction(() => 'Turbo' in window);
    const bar = await page.evaluate(() => {
        const element = document.createElement('div');
        element.className = 'turbo-progress-bar';
        const brand = document.createElement('div');
        brand.className = 'bg-brand';
        document.body.append(element, brand);
        const style = getComputedStyle(element);

        return { position: style.position, height: style.height, color: style.backgroundColor, brand: getComputedStyle(brand).backgroundColor };
    });
    // position and height come from Turbo's own <style>, which needs the nonce of <meta name="csp-nonce">
    expect(bar.position).toBe('fixed');
    expect(bar.height).toBe('3px');
    expect(bar.color).toBe(bar.brand);
});

test('the Progress bars keep their width', { tag: '@demo-app' }, async ({ page }) => {
    await page.goto('/');
    const bars = await page.locator('[role="meter"], [role="progressbar"]').evaluateAll((tracks) =>
        tracks.map((track) => ({
            value: Number(track.getAttribute('aria-valuenow')),
            width: (100 * track.firstElementChild!.getBoundingClientRect().width) / track.getBoundingClientRect().width,
        })),
    );
    expect(bars.length).toBeGreaterThan(0);
    for (const { value, width } of bars) {
        expect(width).toBeCloseTo(value, 0);
    }
});
