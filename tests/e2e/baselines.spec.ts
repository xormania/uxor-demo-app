/*
 * Every committed screenshot belongs to a page test. When a page leaves the list in ./routes, or its test is renamed,
 * its screenshots stay behind and fail this check. Ported from xormania/uxor tests/e2e/examples/baselines.spec.ts at
 * tag 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0): the example app's case (source line 44), with the same
 * assertion; the pages, the viewports and the baselines' directory come from ./routes. The source's other case covers
 * the screenshots of UXor's recipes, which the app does not have.
 */
import { existsSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { demoAppScreenshots, demoPages, viewports } from './routes';
import { expect, test } from './fixtures';

// the app's root, which the baselines' directory in ./routes is relative to
const root = fileURLToPath(new URL('../..', import.meta.url));

/** The files of a directory relative to the app's root. */
const files = (...path: string[]): string[] => {
    const dir = join(root, ...path);
    return existsSync(dir) ? readdirSync(dir) : [];
};

test('every example app screenshot has a page test', { tag: ['@screenshot', '@demo-app'] }, () => {
    const expected = new Set(Object.keys(demoPages).flatMap((name) => Object.keys(viewports).map((viewport) => `${name}-${viewport}.png`)));
    const committed = files(...demoAppScreenshots).filter((file) => file.endsWith('.png'));

    expect(committed.filter((name) => !expected.has(name)), 'screenshots no test compares').toEqual([]);
});
