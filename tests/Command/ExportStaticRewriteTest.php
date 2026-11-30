<?php

// Ported from xormania/uxor 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), demo/tests/Command/ExportStaticRewriteTest.php.
// Changes: the preview links' data set is not ported (a preview route: the app tests only its own pages), and the
// healthy page loses its preview link; a page of the app is any path, not only /demo/...; the notice's link goes to
// UXor's recipe gallery; the base path is the app's; one leading assertion per test that the export command exists.

namespace App\Tests\Command;

use App\Command\ExportStaticCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The static export's rewriting of each page (ExportStaticCommand::rewrite()): a PCRE error, such as its backtrack
 * limit on a large page, fails the export naming the step, where it gave null and the export saved an empty page or
 * left the page unrewritten.
 *
 * The patterns are linear (PCRE makes their repeats possessive), so no realistic page reaches the backtrack limit; a
 * PCRE error still gives null, and must not be saved. Each case turns PCRE's JIT off and sets the backtrack limit to 1,
 * so any match attempt fails, and gives a page that only the step's own pattern starts an attempt on: the steps before
 * it lack their first or a required character in it, start no attempt and pass.
 *
 * PCRE's JIT does not count small backtrack limits, and a pattern compiled with JIT on keeps its JIT code in PHP's
 * pattern cache when pcre.jit is turned off later: a case run after any test that rewrote a page (this class's healthy
 * case, DemoExportTest) would match and pass no error. So each case runs in its own PHP process, where JIT is
 * off before any of the export's patterns is compiled.
 *
 * Within the limit, a page is rewritten with every asset URL under the base path, the stylesheet an inline module of
 * its import map links among them.
 */
final class ExportStaticRewriteTest extends TestCase
{
    /**
     * The import map as the app's production dashboard writes it (7eb83e5, saved from a run of bin/check-no-dev). For
     * the CSS file a script imports (flowbite/dist/flowbite.min.css), AssetMapper writes an inline module that links
     * that file at run time; its address is in backticks.
     */
    private const IMPORT_MAP = <<<'HTML'
        <script type="importmap" data-turbo-track="reload" nonce="ET3eQNscnh3hYub4pG2uXo97">
        {
            "imports": {
                "app": "/assets/app-Yt6aQ3r.js",
                "/assets/stimulus_bootstrap.js": "/assets/stimulus_bootstrap-XNKv09L.js",
                "/assets/styles/app.css": "data:application/javascript,",
                "@symfony/stimulus-bundle": "/assets/@symfony/stimulus-bundle/loader-OHfh7x6.js",
                "@hotwired/stimulus": "/assets/vendor/@hotwired/stimulus/stimulus.index-ryewcoo.js",
                "/assets/@symfony/stimulus-bundle/controllers.js": "/assets/@symfony/stimulus-bundle/controllers-b2RsNMl.js",
                "/assets/@symfony/ux-chartjs/controller.js": "/assets/@symfony/ux-chartjs/controller-2UQRCR0.js",
                "/assets/@symfony/ux-turbo/turbo_controller.js": "/assets/@symfony/ux-turbo/turbo_controller-bFCo5ub.js",
                "/assets/@symfony/ux-turbo/mercure_stream_source_element.js": "/assets/@symfony/ux-turbo/mercure_stream_source_element-FNqOdqt.js",
                "/assets/controllers/alert_controller.js": "/assets/controllers/alert_controller-YR8R2Bx.js",
                "/assets/controllers/avatar_controller.js": "/assets/controllers/avatar_controller-KbhZHNx.js",
                "/assets/controllers/calendar_controller.js": "/assets/controllers/calendar_controller-GI6BWkH.js",
                "/assets/controllers/calendar_display_controller.js": "/assets/controllers/calendar_display_controller-BLl9mYv.js",
                "/assets/controllers/chart_controller.js": "/assets/controllers/chart_controller-1h9MDl2.js",
                "/assets/controllers/drawer_controller.js": "/assets/controllers/drawer_controller-IwNcUth.js",
                "/assets/controllers/form_reset_controller.js": "/assets/controllers/form_reset_controller-yyrjiZN.js",
                "/assets/controllers/mobile_nav_controller.js": "/assets/controllers/mobile_nav_controller-gxDPi7n.js",
                "/assets/controllers/nav_menu_controller.js": "/assets/controllers/nav_menu_controller-LoULuNx.js",
                "/assets/controllers/navbar_controller.js": "/assets/controllers/navbar_controller-Ap7szXZ.js",
                "/assets/controllers/section_nav_controller.js": "/assets/controllers/section_nav_controller-zm7OjQ-.js",
                "/assets/controllers/side_nav_controller.js": "/assets/controllers/side_nav_controller-wAKPLUV.js",
                "/assets/controllers/sidebar_controller.js": "/assets/controllers/sidebar_controller-pGhy6U6.js",
                "/assets/controllers/tabs_controller.js": "/assets/controllers/tabs_controller-brDu8TQ.js",
                "/assets/controllers/theme_toggle_controller.js": "/assets/controllers/theme_toggle_controller-XCXABP5.js",
                "/assets/controllers/toast_controller.js": "/assets/controllers/toast_controller-dbThT6k.js",
                "/assets/controllers/tooltip_controller.js": "/assets/controllers/tooltip_controller-FYxn3hH.js",
                "chart.js": "/assets/vendor/chart.js/chart.js.index-XJ2ZKmA.js",
                "@hotwired/turbo": "/assets/vendor/@hotwired/turbo/turbo.index-J4AkTcK.js",
                "/assets/lib/uxor-turbo.js": "/assets/lib/uxor-turbo-0ve5x_5.js",
                "/assets/lib/uxor-navigation.js": "/assets/lib/uxor-navigation-XVFtSEJ.js",
                "/assets/lib/uxor-floating.js": "/assets/lib/uxor-floating-z1VqaIi.js",
                "@kurkle/color": "/assets/vendor/@kurkle/color/color.index-8p4uYqP.js",
                "/assets/controllers/csrf_protection_controller.js": "/assets/controllers/csrf_protection_controller-xqKUo0u.js",
                "/assets/controllers/revenue_assistant_controller.js": "/assets/controllers/revenue_assistant_controller-Rgac6U_.js",
                "flowbite/dist/flowbite.min.css": "data:application/javascript,document.head.appendChild(Object.assign(document.createElement(`link`),{rel:`stylesheet`,href:`/assets/vendor/flowbite/dist/flowbite.min-iwOjxH8.css`}))"
            }
        }
        </script>
        HTML;

    /**
     * @return iterable<string, array{'rewrite'|'addDemoNotice', string, string, string}>
     */
    public static function failingSteps(): iterable
    {
        // no '/': the steps before it start no attempt
        yield 'the Live controllers' => ['rewrite', '<div data-controller="live x">', '/r/x', "remove Live's controller"];
        // no 'd': only the asset pattern starts
        yield 'the asset URLs' => ['rewrite', '"/assets/a.js"', '/r/x', 'prefix the asset URLs'];
        // no '/', no quote (which the Live pattern requires): only the notice's pattern after <body>
        yield 'the demo notice after <body>' => ['rewrite', '<body>', '/x', 'add the demo notice'];
        // `id="main"` holds a 'd', where the Live pattern would start: the notice before <main>, on its own
        yield 'the demo notice before <main>' => ['addDemoNotice', '<main id="main">', '/x', 'add the demo notice'];
    }

    /**
     * @param 'rewrite'|'addDemoNotice' $method
     */
    #[DataProvider('failingSteps')]
    #[RunInSeparateProcess]
    public function testAPcreErrorFailsTheExportNamingTheStep(string $method, string $html, string $path, string $step): void
    {
        // restored before PHPUnit's own patterns run in this process (TestDox names the test with preg_replace): at a
        // limit of 1 they fail too, and PHPUnit asserts that they did not
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '1');
            self::assertSame('0', ini_get('pcre.jit'));
            ExportStaticCommand::$method($html, '/uxor-demo-app', $path);
            self::fail(\sprintf('no exception: the step "%s" passed a PCRE error on', $step));
        } catch (\RuntimeException $exception) {
            self::assertSame(\sprintf('The static export could not %s on %s: Backtrack limit exhausted.', $step, $path), $exception->getMessage());
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
            ini_set('pcre.jit', (string) $jit);
        }
    }

    public function testAPageIsRewrittenAsBeforeWithinTheLimit(): void
    {
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');
        $html = '<html><body><main id="main"><a href="/uxor-demo-app/login/">x</a>'
            .'<div data-controller="live other"></div><script src="/assets/app.js"></script></main></body></html>';

        self::assertSame(
            '<html><body><div class="border-b border-default bg-neutral-secondary-medium px-4 py-2 text-center text-sm text-body">A static copy of the demo application: its forms do not submit. <a href="https://xormania.github.io/uxor/" class="underline hover:text-heading">Back to the gallery</a></div><main id="main"><a href="/uxor-demo-app/login/">x</a>'
            .'<div data-controller="other"></div><script src="/uxor-demo-app/assets/app.js"></script></main></body></html>',
            ExportStaticCommand::rewrite($html, '/uxor-demo-app', '/'),
        );
    }

    public function testTheStylesheetAnInlineModuleLinksIsPutUnderTheBasePath(): void
    {
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');
        $rewritten = ExportStaticCommand::rewrite('<html><head>'.self::IMPORT_MAP.'</head><body><main id="main"></main></body></html>', '/uxor-demo-app', '/');

        self::assertSame(['/uxor-demo-app/assets/vendor/flowbite/dist/flowbite.min-iwOjxH8.css'], self::inlineStylesheets($rewritten));
    }

    /** @return list<string> the stylesheets the inline (data:) modules of a page's import map link */
    private static function inlineStylesheets(string $html): array
    {
        self::assertSame(1, preg_match('#<script type="importmap"[^>]*>(.*?)</script>#s', $html, $match), 'the page keeps its import map');
        $linked = [];
        foreach (json_decode($match[1], true, flags: \JSON_THROW_ON_ERROR)['imports'] as $address) {
            if (str_starts_with($address, 'data:') && preg_match_all('/\bhref\s*:\s*(["\'`])(.*?)\1/s', rawurldecode(substr($address, strpos($address, ',') + 1)), $hrefs)) {
                array_push($linked, ...$hrefs[2]);
            }
        }

        return $linked;
    }
}
