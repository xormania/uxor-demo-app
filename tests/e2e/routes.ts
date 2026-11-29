/*
 * The app's routes, listed by hand. The source's specs read them from xormania/uxor tests/e2e/inventory.ts (tag 0.3.5,
 * fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), which on import runs a console command of UXor's test host; the app has
 * no such command, so this static list replaces it, with the source's names and order. Paths are the source's /demo
 * paths at the root.
 */

// The layouts and blocks as pages of the app (pages.spec.ts)
export const demoPages = {
    dashboard: '/',
    login: '/login',
    signup: '/signup',
    'forgot-password': '/forgot-password',
    'settings-profile': '/settings/profile',
    'settings-notifications': '/settings/notifications',
    'settings-billing': '/settings/billing',
    'not-found': '/not-found',
    blank: '/blank',
};

// The shell, accessibility and favicon checks also exercise routes without a screenshot baseline.
export const demoRoutePaths = [...Object.values(demoPages), '/revenue-assistant'];
export const demoAppScreenshots = ['tests', 'e2e', 'screenshots'];
export const viewports = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 844 } };

// Where the navbar's Showcase links go: the matching page of UXor's public site, or its gallery
export const showcase = {
    forms: 'https://xormania.github.io/uxor/r/form-theme/',
    allScenarios: 'https://xormania.github.io/uxor/#recipes',
    sideNav: 'https://xormania.github.io/uxor/r/side-nav/',
    mobileNav: 'https://xormania.github.io/uxor/r/mobile-nav/',
    navbarMenus: 'https://xormania.github.io/uxor/r/nav-menu/',
};
