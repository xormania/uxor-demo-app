<?php

namespace App\Tests\Functional;

use App\Command\ExportStaticCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The notice each page of the static tour carries, that its forms do not submit, and where it sits. Ported from the
 * source's DemoExportTest (xormania/uxor 0.3.5, fee660e9, demo/tests/Functional/DemoExportTest.php): at the app's
 * paths, for each of the tour's nine pages, and with the notice linking to UXor's site. The source's test of its
 * preview route is not ported, since the app has none. Each test asserts first that the export command exists, so its
 * absence fails an assertion.
 */
final class DemoExportTest extends WebTestCase
{
    private const NOTICE = 'A static copy of the demo application';
    private const LINK = '<a href="https://xormania.github.io/uxor/" class="underline hover:text-heading">Back to the gallery</a>';

    /** A page as the app answers it: 200, or 404 for the not-found page. */
    private static function page(string $path): string
    {
        $client = static::createClient();
        $client->request('GET', $path);
        self::assertResponseStatusCodeSame('/not-found' === $path ? 404 : 200, $path);

        return (string) $client->getResponse()->getContent();
    }

    /** @return iterable<string, array{string}> the tour's pages on the app layout, beside its sidebar */
    public static function pagesWithSidebar(): iterable
    {
        foreach (['/', '/settings/profile', '/settings/notifications', '/settings/billing'] as $path) {
            yield $path => [$path];
        }
    }

    /** @return iterable<string, array{string}> the tour's pages without a sidebar */
    public static function pagesWithoutSidebar(): iterable
    {
        foreach (['/login', '/signup', '/forgot-password', '/blank', '/not-found'] as $path) {
            yield $path => [$path];
        }
    }

    /**
     * The app layout's sidebar sticks at the top of the window, as tall as the window: the notice of an app page goes
     * in the column beside it, above the content, so the whole sidebar shows with it. Above the sidebar, it pushed the
     * sidebar's bottom out of the window.
     */
    #[DataProvider('pagesWithSidebar')]
    public function testTheDemoNoticeLeavesTheSidebarTheWholeWindowHeight(string $path): void
    {
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');
        $html = ExportStaticCommand::addDemoNotice(self::page($path), '/uxor-demo-app', $path);

        $notice = strpos($html, self::NOTICE);
        $sidebar = strpos($html, 'id="sidebar"');
        $main = strpos($html, '<main id="main"');
        self::assertNotFalse($notice);
        self::assertNotFalse($sidebar);
        self::assertNotFalse($main);
        self::assertGreaterThan($sidebar, $notice, 'the notice comes after the sidebar');
        self::assertLessThan($main, $notice, 'the notice comes before the content');
        self::assertSame(1, substr_count($html, self::NOTICE));
        self::assertStringContainsString(self::LINK, $html);
    }

    #[DataProvider('pagesWithoutSidebar')]
    public function testTheDemoNoticeOpensAPageWithoutSidebar(string $path): void
    {
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');
        $html = ExportStaticCommand::addDemoNotice(self::page($path), '', $path);

        self::assertMatchesRegularExpression('#<body\b[^>]*><div [^>]*>'.self::NOTICE.'#', $html);
        self::assertSame(1, substr_count($html, self::NOTICE));
        self::assertStringContainsString(self::LINK, $html);
    }
}
