<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\AssetMapper\AssetMapper;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Exports the static tour: the nine pages, each as the kernel answers it for a static export, and the compiled assets
 * of the current compile, under the path the site is served from.
 *
 * Ported from UXor 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), demo/src/Command/ExportStaticCommand.php, without
 * its recipe previews and the kit reader they needed: the app holds no path into UXor.
 */
#[AsCommand('app:export-static', description: 'Export the static tour: the nine pages and their compiled assets')]
final class ExportStaticCommand
{
    /** Each page of the static tour, and the file it is saved as. */
    private const PAGES = [
        '/' => 'index.html',
        '/login' => 'login/index.html',
        '/signup' => 'signup/index.html',
        // @mago-expect lint:no-literal-password the forgot-password page's path, not a password
        '/forgot-password' => 'forgot-password/index.html',
        '/settings/profile' => 'settings/profile/index.html',
        '/settings/notifications' => 'settings/notifications/index.html',
        '/settings/billing' => 'settings/billing/index.html',
        '/blank' => 'blank/index.html',
        '/not-found' => 'not-found/index.html',
    ];

    /** The page that must answer 404; every other page must answer 200. */
    private const NOT_FOUND = '/not-found';

    /** Where the notice sends a reader of the static tour: UXor's site. */
    private const UXOR_SITE = 'https://xormania.github.io/uxor/';

    public function __construct(
        #[Autowire(service: 'asset_mapper.importmap.generator')]
        private readonly ImportMapGenerator $importMap,
        #[Autowire(service: 'http_kernel')]
        private readonly HttpKernelInterface $httpKernel,
        #[Autowire(service: 'services_resetter')]
        private readonly ResetInterface $servicesResetter,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'An empty or new directory to write the static tour to')]
        string $dir,
        #[Option(description: 'The path the site is served under, e.g. /uxor-demo-app')]
        string $basePath = '',
    ): int {
        $basePath = rtrim($basePath, '/');
        if ('' !== $basePath && !preg_match('#^(/[A-Za-z0-9._-]+)+$#', $basePath)) {
            $io->error(\sprintf('The base path "%s" is not a URL path like "/uxor-demo-app".', $basePath));

            return Command::INVALID;
        }

        $assets = $this->projectDir . '/public/assets';
        if (!is_file($assets . '/' . AssetMapper::MANIFEST_FILE_NAME)) {
            $io->error(
                'No compiled assets: run "bin/console tailwind:build --minify" and "bin/console asset-map:compile" first.',
            );

            return Command::FAILURE;
        }

        $dir = new StaticTourDirectory($this->projectDir)->outputDirectory($io, $dir);
        if (\is_int($dir)) {
            return $dir;
        }
        new StaticTourAssets($this->importMap, $this->projectDir)->copyAssets($assets, $dir);

        $filesystem = new Filesystem();
        foreach (self::PAGES as $path => $file) {
            $filesystem->dumpFile($dir . '/' . $file, $this->render($basePath, $path));
        }
        $io->success(\sprintf('%d pages and the compiled assets written to %s.', \count(self::PAGES), $dir));

        return Command::SUCCESS;
    }

    private function render(string $basePath, string $path): string
    {
        $request = Request::create($basePath . $path, 'GET', server: [
            'SCRIPT_NAME' => $basePath . '/index.php',
            'SCRIPT_FILENAME' => $this->projectDir . '/public/index.php',
        ]);
        $request->attributes->set('_static_export', true);

        $response = $this->httpKernel->handle($request);
        if ($this->httpKernel instanceof TerminableInterface) {
            $this->httpKernel->terminate($request, $response);
        }
        $this->servicesResetter->reset();

        $status = $response->getStatusCode();
        if ($status !== (self::NOT_FOUND === $path ? 404 : 200)) {
            throw new \RuntimeException(\sprintf('%s answered %d.', $path, $status));
        }

        return self::rewrite((string) $response->getContent(), $basePath, $path);
    }

    /**
     * A page as the static tour saves it: without Live's controller, with its asset URLs under the base path, with forms
     * that do not submit (StaticTourForms), and with the notice that they do not.
     */
    public static function rewrite(string $html, string $basePath, string $path): string
    {
        // Ported from the source as is: a no-op while the app has no Live components (no symfony/ux-live-component).
        // No server answers Live Components here: without their controller, a click does nothing instead of opening
        // Live's error dialog
        $html = self::checked(
            preg_replace_callback(
                '#\bdata-controller="([^"]*)"#',
                static fn(array $match): string => (
                    'data-controller="'
                    . trim(self::checked(
                        preg_replace('#(?:^|\s)live(?=\s|$)#', ' ', $match[1]),
                        "remove Live's controller",
                        $path,
                    ))
                    . '"'
                ),
                $html,
            ),
            "remove Live's controller",
            $path,
        );

        // AssetMapper prints absolute /assets/ URLs, which no base path changes (the compiled JS and CSS refer to each
        // other relatively or through the importmap): the links, preloads and the importmap need the base path. An
        // inline (data:) module of the importmap, which links a CSS file a script imports, writes its address in
        // backticks.
        $html = self::checked(
            preg_replace('#(["\'`])/assets/#', '$1' . $basePath . '/assets/', $html),
            'prefix the asset URLs',
            $path,
        );

        // Unlike the source's export, whose forms still post: a static host answers no form, so none submits
        return StaticTourForms::rewrite(self::addDemoNotice($html, $basePath, $path), $path);
    }

    /**
     * A page of the static tour, with the notice that its forms do not submit: at the top of the page, or with the app
     * layout, at the top of the column beside the sidebar, which sticks as tall as the window (above it, the notice
     * would push the sidebar's bottom out of the window).
     *
     * The base path is not used: the notice links to UXor's own site. It stays in the signature the export's tests call.
     */
    public static function addDemoNotice(string $html, string $basePath, string $path = '/'): string
    {
        $notice = \sprintf(
            '<div class="border-b border-default bg-neutral-secondary-medium px-4 py-2 text-center text-sm text-body">A static copy of the demo application: its forms do not submit. <a href="%s" class="underline hover:text-heading">Back to the gallery</a></div>',
            self::UXOR_SITE,
        );

        if (str_contains($html, '<main id="main"')) {
            return self::checked(
                preg_replace('#<main id="main"#', $notice . '$0', $html, 1),
                'add the demo notice',
                $path,
            );
        }

        return self::checked(preg_replace('#<body\b[^>]*>#', '$0' . $notice, $html, 1), 'add the demo notice', $path);
    }

    /**
     * The result of a preg_replace*() call: PCRE gives null on an error (its backtrack limit on a large page, invalid
     * UTF-8), which would save an empty page or one left unrewritten, so the export fails naming the step instead.
     */
    private static function checked(?string $result, string $step, string $path): string
    {
        return $result ?? throw new \RuntimeException(\sprintf(
            'The static export could not %s on %s: %s.',
            $step,
            $path,
            preg_last_error_msg(),
        ));
    }
}
