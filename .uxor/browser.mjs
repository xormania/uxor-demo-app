import { test as base, expect } from '@playwright/test';
import { recordBrowserDiagnostics } from "../vendor/xormania/uxor/packages/uxor/resources/browser/diagnostics.mjs";

export const test = base.extend({ browserDiagnostics: [recordBrowserDiagnostics, { auto: true }] });
export { expect };
