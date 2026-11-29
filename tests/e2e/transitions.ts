/*
 * Copied from xormania/uxor tests/e2e/transitions.ts at tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), only as
 * far as the app's tests use it (A-TST2): observeTurbo() and turboOperation(), with the event recorder they read. The
 * source's comments about its lab scaffold are left out; the lab's own steps (shown, visit, back, forward, frames) are
 * not copied.
 */
import type { Page } from '@playwright/test';
import { expect } from './fixtures';

/**
 * What a Turbo operation must complete with, observed from Turbo's own events:
 * - a Drive visit, Back or Forward (a restoration visit), a reload: a new `turbo:load` for `url`;
 * - a frame visit promoted to history (`data-turbo-action="advance"`, `Turbo.visit(url, { frame, action })`): a new
 *   `turbo:frame-load` of `frame`, then a new `turbo:load` for `url`, the page visit Turbo starts once the frame has
 *   rendered. The URL changes before the frame renders, and `<html aria-busy>` is absent until that page visit
 *   starts: neither tells the operation is over.
 *
 * `url` is a URL or a path, resolved against the page's URL when the observer is armed and compared without the
 * fragment, its query parameters in any order; a RegExp tested against the full URL; or a predicate. Without it any
 * URL matches.
 */
export type TurboCompletion = {
    url?: string | RegExp | ((url: URL) => boolean);
    frame?: string;
    /** Milliseconds, 10 seconds by default. */
    timeout?: number;
};

/** A Turbo event the observer recorded, numbered in the order the page dispatched them. */
type TurboEvent = { seq: number; type: string; url: string; location: string; frame?: string; newDocument?: boolean };

const DONE = 'completed';

/*
 * Records, in each document of the page, the Turbo events telling an operation's progress, numbered. Installed as an
 * init script (a document loaded later records from its start) and in the current document; runs once per document.
 * Its listeners come from Playwright's scripts, which trackGlobalListeners() leaves out.
 */
function installTurboRecorder() {
    const w = window as any;
    if (w.__turboEvents) {
        return;
    }
    const recorder = (w.__turboEvents = { doc: `${Date.now()}-${Math.random()}`, seq: 0, events: [] as unknown[] });
    const record = (type: string, url: string, frame?: string) => {
        recorder.events.push({ seq: ++recorder.seq, type, url, location: location.href, frame });
        if (recorder.events.length > 500) {
            recorder.events.shift();
        }
    };
    const types = ['turbo:visit', 'turbo:before-render', 'turbo:render', 'turbo:load', 'turbo:frame-render', 'turbo:frame-load', 'turbo:fetch-request-error', 'turbo:frame-missing'];
    for (const type of types) {
        document.addEventListener(
            type,
            (event: any) => {
                const target = event.target as Element | null;
                record(type, event.detail?.url ?? location.href, 'TURBO-FRAME' === target?.tagName ? target.id : undefined);
            },
            true,
        );
    }
    window.addEventListener('popstate', () => record('popstate', location.href), true);
}

const recorded = new WeakSet<Page>();

async function readTurboEvents(page: Page): Promise<{ doc: string; seq: number; events: TurboEvent[] } | null> {
    try {
        return await page.evaluate(() => {
            const recorder = (window as any).__turboEvents;
            return recorder ? { doc: recorder.doc, seq: recorder.seq, events: recorder.events } : null;
        });
    } catch {
        return null; // the document is being replaced: read again
    }
}

function urlMatcher(expected: TurboCompletion['url'], base: string): { test: (url: string) => boolean; describe: string } {
    if (undefined === expected) {
        return { test: () => true, describe: 'any URL' };
    }
    if (expected instanceof RegExp) {
        return { test: (url) => expected.test(url), describe: String(expected) };
    }
    if ('function' === typeof expected) {
        return { test: (url) => expected(new URL(url)), describe: `a URL for which ${expected.name || 'the predicate'} holds` };
    }
    const want = new URL(expected, base);
    // the decoded pairs, compared as pairs: an encoded `&` or `=` inside a value is not a boundary
    const params = (url: URL) => JSON.stringify([...url.searchParams].sort(([a, x], [b, y]) => (a === b ? (x < y ? -1 : x > y ? 1 : 0) : a < b ? -1 : 1)));
    return {
        test: (url) => {
            const actual = new URL(url);
            return actual.origin === want.origin && actual.pathname === want.pathname && params(actual) === params(want);
        },
        describe: want.href,
    };
}

/**
 * Arms an observer of the Turbo operation the next action starts; `done()` waits until that operation has newly
 * completed as `completion` says. Arm it before the action: an event of an earlier operation, the old URL or a
 * missing `aria-busy` cannot satisfy it, and an operation that completes before `done()` is called is not missed.
 * On timeout it fails with what it expected and every Turbo event recorded since it was armed.
 *
 * ```ts
 * const loaded = await observeTurbo(page, { frame: 'orders', url: '/lab/data-table-frame?page=2' });
 * await page.getByRole('link', { name: 'Page 2' }).click();
 * await loaded.done();
 * ```
 */
export async function observeTurbo(page: Page, completion: TurboCompletion = {}): Promise<{ done: () => Promise<void> }> {
    if (!recorded.has(page)) {
        recorded.add(page);
        await page.addInitScript(installTurboRecorder);
    }
    await page.evaluate(installTurboRecorder);
    const armed = await readTurboEvents(page);
    if (!armed) {
        throw new Error('observeTurbo: no Turbo event recorder in the page');
    }
    const url = urlMatcher(completion.url, page.url());
    const expected = completion.frame
        ? `a new turbo:frame-load of #${completion.frame}, then a new turbo:load for ${url.describe}`
        : `a new turbo:load for ${url.describe}`;

    // the events after the armed one: all of a document loaded since
    const since = (read: NonNullable<Awaited<ReturnType<typeof readTurboEvents>>>) =>
        read.doc === armed.doc ? read.events.filter(({ seq }) => seq > armed.seq) : read.events.map((event) => ({ ...event, newDocument: true }));
    const completed = (events: TurboEvent[]) => {
        const frameLoad = completion.frame ? events.findIndex((event) => 'turbo:frame-load' === event.type && event.frame === completion.frame) : -1;
        if (completion.frame && frameLoad < 0) {
            return false;
        }
        return events.slice(frameLoad + 1).some((event) => 'turbo:load' === event.type && url.test(event.url));
    };

    return {
        done: async () => {
            let events: TurboEvent[] = [];
            await expect
                .poll(
                    async () => {
                        const read = await readTurboEvents(page);
                        if (read) {
                            events = since(read);
                        }
                        if (completed(events)) {
                            return DONE;
                        }
                        const seen = events.map((event) => `${event.newDocument ? '(new document) ' : ''}${event.type} ${event.frame ? `#${event.frame} ` : ''}${event.url}`).join('\n  ') || '(none)';
                        return `waiting for ${expected}\nat ${page.url()}, Turbo events since the observer was armed:\n  ${seen}`;
                    },
                    { message: `Turbo operation did not complete: expected ${expected}`, timeout: completion.timeout ?? 10_000, intervals: [25, 50, 100, 250] },
                )
                .toBe(DONE);
        },
    };
}

/** Starts an operation with `action` and waits until it has completed as `completion` says (`observeTurbo`). */
export async function turboOperation(page: Page, completion: TurboCompletion, action: () => Promise<unknown>): Promise<void> {
    const observer = await observeTurbo(page, completion);
    await action();
    await observer.done();
}
