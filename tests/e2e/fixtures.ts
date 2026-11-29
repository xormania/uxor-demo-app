/*
 * Copied from xormania/uxor tests/e2e/fixtures.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), only as far
 * as the app's tests use it; screenshotAnnotation() from tests/e2e/examples/fixtures.ts at the same revision.
 * The page guard is kept whole. It is the app's own test code: the UXor package gives a consumer browser
 * diagnostics and no page guard, so guardPage() and guardedTest come from the source's tests, layered here on the
 * package's test. Changes:
 * - the base test is the UXor package's consumer entry, .uxor/browser.mjs, which attaches the package's browser
 *   diagnostics (the source imported packages/uxor/resources/browser/diagnostics.mjs from its checkout);
 * - the placeholder for blocked images is ./placeholder.png (the source's tests/e2e/examples/placeholder.png);
 * - the guard fixture no longer starts the monthly job's JS coverage (coverage.ts, not copied);
 * - `test` is the guarded test: the source's file-chooser and harsh-conditions fixtures serve no ported test;
 * - the guard is stricter than the source's in one place: the app's exact origin (APP_URL's scheme, host and port) is
 *   the only address a test may reach. A request to any other origin, another port of this machine included, fails
 *   the test at once, a redirect's later hops among them, which page.route() never sees; and no test runs unless
 *   APP_URL names its port. The source's demo is the only server its tests meet, while this app's tests run on
 *   machines with other apps on other ports: once a port of this app answered with a redirect to another app on the
 *   same machine, and a whole run followed it there.
 * Not copied: the release checks' network, dropzone, dialog, clock, Stimulus, event and listener helpers.
 */
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import type { Frame, Locator, Page, Request } from '@playwright/test';
import { test as consumerTest, expect } from '../../.uxor/browser.mjs';

const base = consumerTest as typeof import('@playwright/test')['test'];

const PLACEHOLDER_IMAGE = fileURLToPath(new URL('./placeholder.png', import.meta.url));

type CollectedError = { message: string; httpStatus?: number; url?: string };

/** A known frame visit or event stream that the app closes during the test. */
export type CancelledRequest = { url: string; method: 'GET' | 'POST'; count: number } & (
    { frame: string } | { accept: 'text/event-stream' }
);

type Guard = Awaited<ReturnType<typeof guardPage>>;

/** How each engine names a request the page cancelled (an aborted fetch, a navigation away): Chromium, Firefox, WebKit. */
const CANCELLED = ['net::ERR_ABORTED', 'NS_BINDING_ABORTED', 'Load request cancelled'];

/**
 * The one request type the guard excuses when the browser cancels a request and requests it again: an image. Firefox,
 * under Playwright's request interception (the route below, for requests leaving the demo), cancels a frame's images
 * at a same-document navigation and requests them again (the gallery's preview frames do it as they load). Every other
 * type keeps the usual handling. Calibrated in smoke.spec.ts ("the page guard", "a cancelled local subresource").
 */
const REQUESTED_AGAIN = 'image';

/**
 * WebKit's rejection of a fetch the document still runs when a full load replaces it (a reload, a `goto`): Turbo's
 * prefetch of a link under the pointer rethrows it, unhandled. Dropped in WebKit only, from the full load's request
 * until its document replaces the one on screen; a navigation that fails or leaves the document in place (a 204) ends
 * that window. Calibrated in smoke.spec.ts ("the page guard").
 */
// "Fetch API cannot load <url> due to access control checks.", which Playwright cuts at the URL's "://"
const FETCH_CANCELLED_BY_UNLOAD = [/TypeError: Load failed$/, / due to access control checks\.$/];

/**
 * Firefox's rejection of Turbo's prefetch (a link under the pointer) when a full load cancels its request: Turbo
 * (8.0.23, `PrefetchCache.putLater`) runs `request.perform()` with no catch, and `perform()` rethrows every error but
 * an AbortError, so the TypeError Firefox gives the document's fetches at unload is unhandled. Dropped in Firefox
 * only, for this exact message thrown from Turbo's prefetch (`perform` called by `putLater`, in Turbo's module of the
 * demo), when, as it is thrown, the rejection is its own request's: no prefetch request still runs, and the last one to
 * end failed as cancelled, on the document on screen (after its last commit), never paired before. Firefox reports
 * the error before or after the full load's request, so check() then asks for that load: a main-frame navigation
 * request after that commit, and the document it commits. Calibrated in smoke.spec.ts ("the page guard").
 */
const PREFETCH_CANCELLED_BY_UNLOAD = 'NetworkError when attempting to fetch resource.';
/** Thrown by Turbo's `perform()` (its first frame), from the timer of `putLater` (Turbo's module of the demo). */
const fromTurboPrefetch = (stack: string, baseURL: string | undefined) => {
    const frames = stack.split('\n').map((line) => line.trim());
    const inTurbo = (frame: string, fn: string) => frame.startsWith(`at ${fn} (${baseURL}/assets/vendor/@hotwired/turbo/`);
    return inTurbo(frames[1] ?? '', 'perform') && frames.some((frame) => inTurbo(frame, 'setTimeout handler*putLater'));
};

/**
 * Records every Content Security Policy violation of the page and its frames. The demo enforces a strict policy
 * (demo/src/EventListener/SecurityHeadersListener.php): a violation means some markup needs `'unsafe-inline'`.
 * Chromium also logs each one as a console error.
 */
export async function recordCspViolations(page: Page): Promise<string[]> {
    const violations: string[] = [];
    await page.exposeBinding('__recordCspViolation', (_source, violation: string) => void violations.push(violation));
    await page.addInitScript(() => {
        document.addEventListener(
            'securitypolicyviolation',
            (event) => {
                const blocked = event.blockedURI || 'inline';
                const sample = event.sample ? `: ${event.sample}` : '';
                (window as any).__recordCspViolation(`${event.effectiveDirective} blocked ${blocked} on ${event.documentURI}${sample}`);
            },
            true,
        );
    });

    return violations;
}

/** Records preloads and runtime imports of the lazy autocomplete packages. */
export function collectAutocompleteAssetRequests(page: Page): string[] {
    const paths: string[] = [];
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (/^\/assets\/(?:@symfony\/ux-autocomplete|vendor\/(?:tom-select|@orchidjs))\//.test(path)) {
            paths.push(path);
        }
    });
    return paths;
}

/**
 * The guard's route leaves the demo's own URLs and in-browser blob: and data: URLs to the browser. WebKit can send
 * object URLs through Playwright's route interception, where the placeholder would replace the actual preview.
 * Playwright's server, beside the browser, matches a RegExp or a glob itself and hands the test's process only
 * the requests that match, while a function makes it hand over every request of the page and wait for the answer, the
 * demo's own scripts, styles and fonts included (in CI, a round trip from the browser's container to the runner and
 * back). The guard sees the demo's requests through the page's events, never through this route.
 */
export function leavingTheDemo(baseURL: string | undefined): RegExp {
    const local = `${new URL(baseURL ?? '').origin}/`.replace(/[\\^$.*+?()[\]{}|/]/g, (character) => `\\${character}`);
    return new RegExp(`^(?!${local}|blob:|data:)`);
}

/**
 * The checks every test of every project runs. Requests leaving the demo are blocked (images get a local placeholder),
 * and the test fails on a console error, an uncaught page error, a Content Security Policy violation, or a local
 * request that fails or answers >= 400.
 *
 * `allowHttpError(url, status)` accepts exactly that response, `url` being a RegExp or 'document' (the page's own
 * document, in the main frame): the response itself and Chromium's matching "Failed to load resource" console message
 * are dropped, nothing else.
 *
 * `allowCancelledRequest({ url, method, frame, count })` accepts at most `count` requests that fail as cancelled
 * (CANCELLED: each engine's text) and match all of: this exact URL (same origin), this method, and the `Turbo-Frame`
 * header naming `frame`. For a closed EventSource, `accept: 'text/event-stream'` matches the stream's Accept header.
 * Any other failed request, or one more than `count`, still fails the test.
 */
/** The guard's answer to a request leaving the app: the running test fails at once, with the address. */
const failAtOnce = (message: string) => void expect.soft(message, message).toBe('');

export async function guardPage(
    page: Page,
    baseURL: string | undefined,
    onLeave: (message: string) => void = failAtOnce,
) {
    const errors: CollectedError[] = [];
    const allowed: { url: RegExp | 'document'; status: number }[] = [];
    const cancellable: CancelledRequest[] = [];
    const documents = new Set<string>(); // the URLs the main frame navigated to
    // a full load's request, from its start until its document replaces the one on screen (or it fails: no document)
    let pendingDocument: Request | null = null;
    const engine = page.context().browser()?.browserType().name();
    const webkit = 'webkit' === engine;
    // in order of the events: local prefetch requests (when each ended, cancelled or not), main-frame navigation
    // requests and documents (commits), and Turbo's prefetch rejections (PREFETCH_CANCELLED_BY_UNLOAD) with the request
    // each one ends, if any, and the last commit before it; check() asks for the full load after that commit
    type Prefetch = { ended?: number; cancelled?: boolean; paired?: boolean };
    let step = 0;
    const prefetches = new Map<Request, Prefetch>();
    const prefetchRejections: { request: Prefetch | null; previousCommit: number }[] = [];
    const navigations: number[] = [];
    const commits: number[] = [];
    const prefetchEnded = (request: Request, cancelled: boolean) => {
        const prefetch = prefetches.get(request);
        if (prefetch) {
            prefetch.ended = ++step;
            prefetch.cancelled = cancelled;
        }
    };
    if (!baseURL) {
        throw new Error("the page guard needs the app's address: set APP_URL");
    }
    // the app's exact origin, from APP_URL: the only address a test may reach
    const origin = new URL(baseURL).origin;
    const isLocal = (url: string) => URL.canParse(url) && new URL(url).origin === origin;
    const cspViolations = await recordCspViolations(page);

    await page.route(leavingTheDemo(baseURL), (route) => ('image' === route.request().resourceType() ? route.fulfill({ path: PLACEHOLDER_IMAGE }) : route.abort()));
    // Any request to another origin fails the test at once, the later hops of a redirect included: the route above sees
    // only a request's first URL. onLeave fails the running test with the address, the page is closed so that it goes
    // no further, and check() reports the address again.
    let left = false;
    page.on('request', (request) => {
        const url = request.url();
        if (left || !/^(https?|wss?):/.test(url) || isLocal(url)) {
            return;
        }
        left = true;
        const from = request.redirectedFrom();
        const message = `left the app for ${url}${from ? `, redirected from ${from.url()}` : ''}`;
        errors.push({ message });
        onLeave(message);
        void page.close({ reason: message }).catch(() => undefined);
    });

    // a local image the browser cancelled, held until check(): excused only if the same URL is requested again from the
    // same frame, by the same document (no navigation request of that frame between the two requests), after the
    // cancellation, and that request is received (an answer below 400). Decided in check(), from what was recorded
    let order = 0;
    const documentsOf = new WeakMap<Frame, number>(); // the navigation requests of each frame so far
    const sent = new WeakMap<Request, { order: number; documents: number }>();
    const answered = new WeakMap<Request, number>();
    const received: { url: string; frame: Frame; order: number; documents: number }[] = [];
    const cancelledImages: { request: Request; failedAt: number }[] = [];
    page.on('request', (request) => {
        if (request.isNavigationRequest()) {
            documentsOf.set(request.frame(), (documentsOf.get(request.frame()) ?? 0) + 1);
        }
        sent.set(request, { order: ++order, documents: documentsOf.get(request.frame()) ?? 0 });
    });
    page.on('response', (response) => answered.set(response.request(), response.status()));
    page.on('requestfinished', (request) => {
        const status = answered.get(request);
        const at = sent.get(request);
        if (undefined !== status && status < 400 && undefined !== at) {
            received.push({ url: request.url(), frame: request.frame(), ...at });
        }
    });
    const requestedAgain = ({ request, failedAt }: { request: Request; failedAt: number }) =>
        received.some((again) => again.url === request.url() && again.frame === request.frame() && again.order > failedAt && again.documents === sent.get(request)?.documents);

    page.on('request', (request) => {
        if (request.isNavigationRequest() && request.frame() === page.mainFrame()) {
            documents.add(request.url());
            pendingDocument = request;
            navigations.push(++step);
        } else if ('prefetch' === request.headers()['x-sec-purpose'] && isLocal(request.url())) {
            prefetches.set(request, {});
        }
    });
    page.on('framenavigated', (frame) => {
        if (frame === page.mainFrame()) {
            pendingDocument = null;
            commits.push(++step);
        }
    });
    page.on('console', (message) => {
        const url = message.location().url;
        // a blocked request leaving the demo logs its failure at its own URL
        if ('error' !== message.type() || (url && !isLocal(url))) {
            return;
        }
        const failedLoad = message.text().match(/^Failed to load resource: the server responded with a status of (\d+)/);
        errors.push({
            message: `console: ${message.text()}`,
            httpStatus: failedLoad ? Number(failedLoad[1]) : undefined,
            url: failedLoad ? url : undefined,
        });
    });
    page.on('pageerror', (error) => {
        // the document being replaced: what it still had running is cancelled, which nobody sees
        if (webkit && pendingDocument && FETCH_CANCELLED_BY_UNLOAD.some((pattern) => pattern.test(error.message))) {
            return;
        }
        if ('firefox' === engine && PREFETCH_CANCELLED_BY_UNLOAD === error.message && fromTurboPrefetch(error.stack ?? '', origin)) {
            // the request this rejection ends: none still running, the last to end, cancelled on this document
            const previousCommit = commits.at(-1) ?? 0;
            const requests = [...prefetches.values()];
            const last = requests.reduce<Prefetch | null>((latest, request) => ((request.ended ?? 0) > (latest?.ended ?? 0) ? request : latest), null);
            const own = requests.every((request) => undefined !== request.ended) && last?.cancelled && !last.paired && last.ended! > previousCommit ? last : null;
            if (own) {
                own.paired = true;
            }
            prefetchRejections.push({ request: own, previousCommit });
            return;
        }
        errors.push({ message: `pageerror: ${error.message}` });
    });
    page.on('requestfinished', (request) => prefetchEnded(request, false));
    page.on('response', (response) => {
        if (response.status() >= 400 && isLocal(response.url())) {
            errors.push({ message: `http ${response.status()}: ${response.url()}`, httpStatus: response.status(), url: response.url() });
        }
    });
    page.on('requestfailed', (request) => {
        if (request === pendingDocument) {
            pendingDocument = null; // the document on screen stays (a 204 answer, a download)
        }
        const aborted = CANCELLED.includes(request.failure()?.errorText ?? '');
        prefetchEnded(request, aborted);
        // Turbo 8 prefetches a link on hover and cancels the request when the pointer leaves it
        const cancelledPrefetch = 'prefetch' === request.headers()['x-sec-purpose'] && aborted;
        // a request the test interrupts on purpose (allowCancelledRequest), each allowance used at most `count` times
        const expected =
            aborted &&
            cancellable.find(
                (allowance) =>
                    allowance.count > 0 &&
                    allowance.url === request.url() &&
                    allowance.method === request.method() &&
                    ('frame' in allowance ? allowance.frame === request.headers()['turbo-frame'] : allowance.accept === request.headers().accept),
            );
        if (expected) {
            expected.count--;
        } else if (isLocal(request.url()) && aborted && REQUESTED_AGAIN === request.resourceType()) {
            cancelledImages.push({ request, failedAt: ++order });
        } else if (isLocal(request.url()) && !cancelledPrefetch) {
            errors.push({ message: `requestfailed: ${request.method()} ${request.url()} ${request.failure()?.errorText}` });
        }
    });

    const isAllowed = ({ httpStatus, url }: CollectedError) =>
        undefined !== httpStatus &&
        undefined !== url &&
        allowed.some((a) => a.status === httpStatus && ('document' === a.url ? documents.has(url) : a.url.test(url)));

    return {
        allowHttpError: (url: RegExp | 'document', status: number) => void allowed.push({ url, status }),
        allowCancelledRequest: (allowance: CancelledRequest) => {
            if (!isLocal(allowance.url)) {
                throw new Error(`allowCancelledRequest: ${allowance.url} is not a URL of the demo`);
            }
            cancellable.push({ ...allowance });
        },
        check: () => {
            // each of Turbo's prefetch rejections, its own request cancelled, needs the full load that cancelled it: a
            // main-frame navigation request after the last commit before the rejection, and the document it commits
            const unmatchedRejections = prefetchRejections.filter(({ request, previousCommit }) => {
                const load = navigations.find((navigation) => navigation > previousCommit);
                return null === request || undefined === load || !commits.some((commit) => commit > load);
            });
            const unexpected = [
                ...errors.filter((error) => !isAllowed(error)).map(({ message }) => message),
                ...unmatchedRejections.map(() => `pageerror: ${PREFETCH_CANCELLED_BY_UNLOAD}`),
                ...cspViolations.map((violation) => `csp: ${violation}`),
                ...cancelledImages
                    .filter((cancelled) => !requestedAgain(cancelled))
                    .map(({ request }) => `requestfailed: ${request.method()} ${request.url()} ${request.failure()?.errorText}`),
            ];
            expect(unexpected, 'console errors, page errors, CSP violations or failed requests').toEqual([]);
        },
    };
}

/**
 * The checks of guardPage() on every test; a test expecting an HTTP error allows it with `allowHttpError`, a test
 * interrupting a frame visit on purpose allows its cancelled request with `allowCancelledRequest`.
 */
export const guardedTest = base.extend<{
    pageGuard: Guard;
    allowHttpError: (url: RegExp, status: number) => void;
    allowCancelledRequest: (allowance: CancelledRequest) => void;
    /** Status expected specifically from a main-frame document, such as the rendered 404 page. */
    documentStatus: number | undefined;
}, { appAddress: string }>({
    // before any test of a worker: APP_URL must name its port, so that no default port reaches another server
    appAddress: [
        async ({}, use) => {
            const address = process.env.APP_URL ?? '';
            if (!/^https?:\/\/[^/?#@]+:\d+(?:[/?#]|$)/.test(address)) {
                throw new Error(
                    `APP_URL must be the app's address with its port, such as http://localhost:8080, not "${address}"`,
                );
            }
            await use(new URL(address).origin);
        },
        { scope: 'worker', auto: true },
    ],
    documentStatus: [undefined, { option: true }],
    pageGuard: [
        async ({ page, baseURL, documentStatus }, use) => {
            const guard = await guardPage(page, baseURL);
            if (documentStatus !== undefined) guard.allowHttpError('document', documentStatus);
            await use(guard);
            guard.check();
        },
        { auto: true },
    ],
    allowHttpError: async ({ pageGuard }, use) => use(pageGuard.allowHttpError),
    allowCancelledRequest: async ({ pageGuard }, use) => use(pageGuard.allowCancelledRequest),
});

export const test = guardedTest;

export { expect };

/**
 * Waits until the current Turbo visit has rendered the server's response. A visit to a page Turbo has cached first
 * shows that snapshot as a preview (`data-turbo-preview` on <html>), so the new page's content is visible while its
 * request is still running, and going Back or away then cancels the request. Turbo marks <html> `aria-busy` from
 * the start of a visit to its end.
 */
export async function turboVisitDone(page: Page): Promise<void> {
    const html = page.locator('html');
    await expect(html).not.toHaveAttribute('aria-busy');
    await expect(html).not.toHaveAttribute('data-turbo-preview');
}

/** The checks of a document markDocument() marked. */
export type SameDocument = { expectKept: () => Promise<void>; expectReplaced: () => Promise<void> };

/**
 * Marks the document on screen, to check that what follows kept it (Turbo rendered the next page in place) or replaced
 * it (a full load). `expectKept()` fails at once when the marker is gone: a link or form fell back to a full load (a
 * Turbo Drive regression, a `data-turbo="false"` too many, a 500 answered with a full load). `expectReplaced()` waits
 * for the full load the step started, a new document without the marker.
 */
export async function markDocument(page: Page): Promise<SameDocument> {
    await page.evaluate(() => ((window as any).__sameDocument = true));

    return {
        expectKept: async () => {
            expect(await page.evaluate(() => (window as any).__sameDocument), 'the document marked is still on screen: no full load').toBe(true);
        },
        expectReplaced: async () => {
            await expect.poll(() => page.evaluate(() => (window as any).__sameDocument), { message: 'a full load replaced the document marked' }).toBeUndefined();
        },
    };
}

/**
 * Records, in each document the page loads from now on, whether `<html>` has the `dark` class when `<body>` starts
 * parsing, i.e. before the first paint: a flash of the wrong theme reads as the other value. Call it before the
 * `goto`; the reader returns the value of the document on screen.
 */
export async function recordDarkAtFirstBody(page: Page): Promise<() => Promise<boolean | undefined>> {
    await page.addInitScript(() => {
        new MutationObserver((_, observer) => {
            if (document.body) {
                (window as any).__darkAtFirstBody = document.documentElement.classList.contains('dark');
                observer.disconnect();
            }
        }).observe(document, { childList: true, subtree: true });
    });

    return () => page.evaluate(() => (window as any).__darkAtFirstBody as boolean | undefined);
}

/**
 * Waits until every element of the page naming a controller in `data-controller` has that controller connected
 * (lazy ones loaded): the widgets are mounted, so a scan or a check reads what they render, not the server's markup
 * before them. Fails naming the elements and identifiers still waiting. Reads the demo's application
 * (`window.Stimulus`); a controller's own asynchronous work after `connect()` (an editor's mount) is the spec's to await.
 * `csrf-protection` is left out: Symfony's csrf_protection_controller.js is a module of document listeners whose
 * default export is a string, so no controller ever connects for it.
 */
export async function controllersConnected(page: Page): Promise<void> {
    await expect
        .poll(
            () =>
                page.evaluate(() => {
                    const app = (window as any).Stimulus;
                    if (!app) {
                        return ['no Stimulus application on window.Stimulus'];
                    }
                    const connected = new Map<Element, Set<string>>();
                    for (const { element, identifier } of app.controllers as { element: Element; identifier: string }[]) {
                        (connected.get(element) ?? connected.set(element, new Set()).get(element)!).add(identifier);
                    }
                    const waiting: string[] = [];
                    for (const element of document.querySelectorAll('[data-controller]')) {
                        for (const identifier of element.getAttribute('data-controller')!.split(/\s+/).filter((id) => id && 'csrf-protection' !== id)) {
                            if (!connected.get(element)?.has(identifier)) {
                                waiting.push(`${element.localName}${element.id ? `#${element.id}` : ''}: ${identifier}`);
                            }
                        }
                    }
                    return waiting;
                }),
            { message: 'controllers named in data-controller and not connected' },
        )
        .toEqual([]);
}

/**
 * What an axe scan fails on: `impact` `serious` counts serious and critical violations (the suite's gate for whole
 * pages), `all` every violation (a component's own markup, scoped with `include`); `include` and `exclude` are CSS
 * selectors of the part scanned.
 */
export type A11yPolicy = { impact: 'serious' | 'all'; include?: string; exclude?: string };

/**
 * Scans the page as it is now with axe and fails on the violations the policy counts, each as
 * `<rule> (<impact>): <targets>`. The spec drives the state first (opened, focused, invalid, themed) and keeps its own
 * expectations of it; this owns only the scan, the policy and the report. Not a conformance claim: axe finds what
 * automated rules can find.
 */
export async function expectA11y(page: Page, policy: A11yPolicy, label?: string): Promise<void> {
    // the state the spec drove, settled: a color transition it started (a tab's fill on selection) is finished, or axe
    // can read its colors half-way. Endless (a spinner) and paused animations (a hovered toast's timer) are not awaited
    await page.evaluate(() =>
        Promise.all(
            document
                .getAnimations()
                .filter((animation) => 'running' === animation.playState && Number.isFinite(animation.effect?.getComputedTiming().endTime ?? Infinity))
                .map((animation) => animation.finished.catch(() => undefined)),
        ),
    );
    // axe.run in the page itself (legacy mode), not runPartial here and finishRun in a blank page of its own: the same
    // results, without injecting axe a second time and opening a page per scan. Safe because every frame of the demo
    // has its origin; legacy mode does not scan a cross-origin frame (docs/TESTING.md, *Accessibility*)
    let builder = new AxeBuilder({ page }).setLegacyMode();
    if (policy.include) {
        builder = builder.include(policy.include);
    }
    if (policy.exclude) {
        builder = builder.exclude(policy.exclude);
    }
    const results = await builder.analyze();
    const counted = results.violations
        .filter((violation) => 'all' === policy.impact || 'serious' === violation.impact || 'critical' === violation.impact)
        .map((violation) => `${violation.id} (${violation.impact}): ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`);
    const scope = [policy.include && `in ${policy.include}`, policy.exclude && `without ${policy.exclude}`].filter(Boolean).join(' ');
    expect(counted, [label, `${'all' === policy.impact ? 'any' : 'serious/critical'} axe violations`, scope].filter(Boolean).join(': ')).toEqual([]);
}

/** A screenshot test's details: its baseline, and the @screenshot tag that keeps it out of Firefox and WebKit (playwright.config.ts). */
export const screenshotAnnotation = (name: string[]) => ({
    tag: '@screenshot',
    annotation: { type: 'screenshot', description: name.join('/') },
});
