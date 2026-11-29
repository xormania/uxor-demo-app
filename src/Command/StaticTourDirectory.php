<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Path;

/**
 * The directory the static tour is written to, chosen for the export command: outside the application, and new or
 * empty, so no earlier export is mixed in.
 */
final class StaticTourDirectory
{
    public function __construct(
        private readonly string $projectDir,
    ) {}

    /**
     * The directory to write the static tour to, made absolute: outside the application, and new or empty, so no
     * earlier export is mixed in. For any other, the reason is shown and the command's exit status returned.
     */
    public function outputDirectory(SymfonyStyle $io, string $dir): int|string
    {
        // Untested: no test can make getcwd() fail in the process that runs it.
        $cwd = getcwd();
        if (false === $cwd) {
            $io->error(
                'The current directory cannot be read, so the directory for the static tour cannot be resolved.',
            );

            return Command::FAILURE;
        }
        $dir = Path::makeAbsolute($dir, $cwd);
        if (Path::isBasePath($dir, $this->projectDir) || Path::isBasePath($this->projectDir, $dir)) {
            $io->error('Choose a directory outside the application for the static tour.');

            return Command::INVALID;
        }
        if (is_link($dir) || file_exists($dir) && !is_dir($dir)) {
            $io->error(\sprintf(
                '%s is not an empty directory. Choose an empty or new one, so no earlier export is mixed in.',
                $dir,
            ));

            return Command::INVALID;
        }
        if (file_exists($dir)) {
            // scandir() reports why it failed as a warning: keep it for the message, so it does not escape the command.
            $reason = 'no reason given';
            set_error_handler(static function (int $_level, string $message) use (&$reason): bool {
                $reason = $message;

                return true;
            });
            try {
                $entries = scandir($dir);
            } finally {
                restore_error_handler();
            }
            if (false === $entries) {
                $io->error(\sprintf('%s cannot be listed, so it cannot be checked to be empty: %s', $dir, $reason));

                return Command::INVALID;
            }
            if ([] !== array_diff($entries, ['.', '..'])) {
                $io->error(\sprintf(
                    '%s is not an empty directory. Choose an empty or new one, so no earlier export is mixed in.',
                    $dir,
                ));

                return Command::INVALID;
            }
        }

        return $dir;
    }
}
