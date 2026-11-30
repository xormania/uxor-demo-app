<?php

namespace App\Tests\Command;

use App\Command\ExportStaticCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The app's static export. It writes the nine pages, each as the kernel answers it for a static export, and the
 * compiled assets of the current compile only, under the base path. A page answering anything but 200, or a not-found
 * page answering anything but 404, fails the export and names the page.
 *
 * The command is built as the source's ExportStaticAssetsTest built it (xormania/uxor 0.3.5, fee660e9,
 * demo/tests/Command/ExportStaticAssetsTest.php), with stubs for the kernel and the importmap, and without the kit
 * reader the app has none of (it holds no path into a UXor checkout). So no page of the app is needed here: the pages
 * are built and tested elsewhere, and their notice and its placement are DemoExportTest's. Each test asserts first that
 * the command exists, so its absence fails an assertion.
 *
 * A compiled assets' manifest or an import map entrypoint that is not what AssetMapper writes fails the export before
 * it writes anything, naming what it found; an output directory that cannot be listed fails it, naming the directory.
 */
final class ExportStaticCommandTest extends TestCase
{
    /** Each page the static tour holds, at the app's paths (the source's /demo pages are at the root), and its file. */
    private const PAGES = [
        '/' => 'index.html',
        '/login' => 'login/index.html',
        '/signup' => 'signup/index.html',
        '/forgot-password' => 'forgot-password/index.html',
        '/settings/profile' => 'settings/profile/index.html',
        '/settings/notifications' => 'settings/notifications/index.html',
        '/settings/billing' => 'settings/billing/index.html',
        '/blank' => 'blank/index.html',
        '/not-found' => 'not-found/index.html',
    ];
    private const BASE = '/uxor-demo-app';

    private Filesystem $files;
    private string $root;
    /** @var array<string, bool> each path the kernel was asked for, and whether it was asked as a static export */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->files = new Filesystem();
        $this->root = sys_get_temp_dir().'/app-export-'.bin2hex(random_bytes(8));
        $assets = $this->root.'/app/public/assets';
        $this->files->dumpFile($assets.'/manifest.json', '{"styles/app.css":"/assets/styles/app-current.css"}');
        foreach (['styles/app-current.css', 'styles/app-retired.css', 'entrypoint.app.json', 'entrypoint.retired.json', 'importmap.json'] as $file) {
            $this->files->dumpFile($assets.'/'.$file, 'fixture');
        }
    }

    protected function tearDown(): void
    {
        $this->files->remove($this->root);
    }

    /**
     * @param array<string, int> $statuses a status for a path; otherwise 200, and 404 for the not-found page
     * @param list<mixed> $entrypoints the import map's entrypoint names
     * @param string|null $dir the output directory; otherwise <root>/output
     */
    private function export(array $statuses = [], array $entrypoints = ['app'], ?OutputInterface $output = null, ?string $dir = null): int
    {
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');

        $kernel = self::createStub(HttpKernelInterface::class);
        $kernel->method('handle')->willReturnCallback(function (Request $request) use ($statuses): Response {
            $path = $request->getPathInfo();
            $this->requested[$path] = true === $request->attributes->get('_static_export');

            return new Response('<html><body><main id="main">'.$path.'</main></body></html>', $statuses[$path] ?? ('/not-found' === $path ? 404 : 200));
        });
        $imports = self::createStub(ImportMapGenerator::class);
        $imports->method('getEntrypointNames')->willReturn($entrypoints);
        $export = new ExportStaticCommand(
            importMap: $imports,
            httpKernel: $kernel,
            servicesResetter: self::createStub(ResetInterface::class),
            projectDir: $this->root.'/app',
        );

        return $export(new SymfonyStyle(new ArrayInput([]), $output ?? new NullOutput()), $dir ?? $this->root.'/output', self::BASE);
    }

    public function testTheExportWritesTheNinePagesAsStaticExportsUnderTheBasePath(): void
    {
        self::assertSame(Command::SUCCESS, $this->export());

        self::assertSame(array_fill_keys(array_keys(self::PAGES), true), $this->requested, 'each page requested once, as a static export');
        foreach (self::PAGES as $file) {
            self::assertFileExists($this->root.'/output/'.$file);
            self::assertStringContainsString('A static copy of the demo application', $this->files->readFile($this->root.'/output/'.$file), $file);
        }
        $written = iterator_to_array((new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root.'/output', \FilesystemIterator::SKIP_DOTS))));
        $pages = array_filter(array_keys($written), static fn (string $path): bool => str_ends_with($path, '/index.html'));
        self::assertCount(9, $pages, 'nine pages and no other');
    }

    public function testTheExportPublishesOnlyTheAssetsOfTheCurrentCompile(): void
    {
        self::assertSame(Command::SUCCESS, $this->export());

        foreach (['styles/app-current.css', 'manifest.json', 'entrypoint.app.json', 'importmap.json'] as $file) {
            self::assertFileExists($this->root.'/output/assets/'.$file);
        }
        self::assertFileDoesNotExist($this->root.'/output/assets/styles/app-retired.css');
        self::assertFileDoesNotExist($this->root.'/output/assets/entrypoint.retired.json');
    }

    /** @return iterable<string, array{string, int}> */
    public static function failingPages(): iterable
    {
        yield 'a server error' => ['/settings/billing', 500];
        yield 'a missing dashboard' => ['/', 404];
        yield 'a redirect' => ['/login', 302];
        yield 'a not-found page that answers 200' => ['/not-found', 200];
    }

    #[DataProvider('failingPages')]
    public function testAPageThatAnswersOtherwiseFailsTheExportNamingIt(string $path, int $status): void
    {
        try {
            $this->export([$path => $status]);
            self::fail(\sprintf('no exception: %s answered %d and the export went on', $path, $status));
        } catch (AssertionFailedError $failure) {
            throw $failure; // PHPUnit's own failures are runtime exceptions too: they are not the export's
        } catch (\RuntimeException $exception) {
            self::assertSame(\sprintf('%s answered %d.', $path, $status), $exception->getMessage());
        }
    }

    /**
     * How an export that should fail ended: "returned <status>" or "threw <class>", the words of $words that what it said
     * lacks (its output, with the lines a console wraps joined, or the exception's message), and the files it wrote to
     * <root>/output.
     *
     * @param list<string> $words
     * @param list<mixed> $entrypoints
     * @return array{string, list<string>, list<string>}
     */
    private function failure(array $words, array $entrypoints = ['app'], ?string $dir = null): array
    {
        $output = new BufferedOutput();
        try {
            $status = $this->export([], $entrypoints, $output, $dir);
            [$ended, $said] = ['returned '.$status, (string) preg_replace('/\s+/', ' ', $output->fetch())];
        } catch (AssertionFailedError $failure) {
            throw $failure;
        } catch (\Throwable $thrown) {
            [$ended, $said] = ['threw '.$thrown::class, $thrown->getMessage()];
        }
        $output = $this->root.'/output';
        $written = [];
        if (is_dir($output)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($output, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $written[] = substr((string) $file, \strlen($output) + 1);
            }
        }
        sort($written);

        return [$ended, array_values(array_filter($words, static fn (string $word): bool => !str_contains($said, $word))), $written];
    }

    public function testAManifestThatIsNotAMapFailsTheExportBeforeAnythingIsWritten(): void
    {
        $this->files->dumpFile($this->root.'/app/public/assets/manifest.json', '"x"');

        self::assertSame(['threw UnexpectedValueException', [], []], $this->failure(['manifest', 'string']));
    }

    public function testAnEntrypointNameThatIsNotAStringFailsTheExportBeforeAnythingIsWritten(): void
    {
        // a float, so that its type's name cannot be read in the word "entrypoint" (as "int" can)
        self::assertSame(['threw UnexpectedValueException', [], []], $this->failure(['entrypoint', 'float'], [1.5]));
    }

    public function testAnOutputDirectoryThatCannotBeListedFailsTheExportNamingIt(): void
    {
        // registered for this case alone, and removed whatever it ends with
        stream_wrapper_register('unlistable', UnlistableDirectory::class);
        try {
            self::assertSame(['returned '.Command::INVALID, [], []], $this->failure(['unlistable:///output', 'cannot be listed'], dir: 'unlistable:///output'));
        } finally {
            stream_wrapper_unregister('unlistable');
        }
    }

    public function testTheExportNeedsTheCompiledAssets(): void
    {
        $this->files->remove($this->root.'/app/public/assets/manifest.json');

        self::assertSame(Command::FAILURE, $this->export());
        self::assertFileDoesNotExist($this->root.'/output/index.html');
    }
}
