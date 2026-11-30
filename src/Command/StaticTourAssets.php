<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\AssetMapper\AssetMapper;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * The static tour's compiled assets, copied for the export command: only those the current compile names, so removed
 * styles and scripts cannot reappear in the tour.
 */
final class StaticTourAssets
{
    public function __construct(
        private readonly ImportMapGenerator $importMap,
        private readonly string $projectDir,
    ) {}

    /**
     * Copies the compiled assets the manifest in $assets names, and the metadata AssetMapper reads them by, into $dir.
     */
    public function copyAssets(string $assets, string $dir): void
    {
        $filesystem = new Filesystem();
        // AssetMapper keeps old fingerprinted assets on a warm build. Publish only the files named by this compile, so
        // removed styles and scripts cannot reappear in the tour.
        $manifest = json_decode(
            $filesystem->readFile($assets . '/' . AssetMapper::MANIFEST_FILE_NAME),
            true,
            flags: \JSON_THROW_ON_ERROR,
        );
        if (!\is_array($manifest)) {
            throw new \UnexpectedValueException(\sprintf(
                'The compiled assets\' manifest is not a list of assets: %s.',
                get_debug_type($manifest),
            ));
        }
        // The entrypoints' names are checked before anything is copied, so a bad one leaves the directory empty.
        $metadata = [AssetMapper::MANIFEST_FILE_NAME, ImportMapGenerator::IMPORT_MAP_CACHE_FILENAME];
        foreach ($this->importMap->getEntrypointNames() as $entrypoint) {
            if (!\is_string($entrypoint)) {
                throw new \UnexpectedValueException(\sprintf(
                    'An import map entrypoint is not named by a string: %s.',
                    get_debug_type($entrypoint),
                ));
            }
            $metadata[] = \sprintf(ImportMapGenerator::ENTRYPOINT_CACHE_FILENAME_PATTERN, $entrypoint);
        }
        foreach ($manifest as $path) {
            if (!\is_string($path) || !str_starts_with($path, '/assets/') || !Path::isBasePath('/assets', $path)) {
                throw new \UnexpectedValueException(\sprintf(
                    'Compiled asset lies outside /assets/: %s.',
                    \is_string($path) ? $path : get_debug_type($path),
                ));
            }
            $filesystem->copy($this->projectDir . '/public' . $path, $dir . $path);
        }
        foreach ($metadata as $file) {
            $filesystem->copy($assets . '/' . $file, $dir . '/assets/' . $file);
        }
    }
}
