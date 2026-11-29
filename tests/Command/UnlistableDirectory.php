<?php

namespace App\Tests\Command;

/**
 * A stream wrapper for a directory that cannot be listed, whoever runs the tests: url_stat() makes every path a
 * directory, and dir_opendir() refuses to open it, so scandir() gives false. Root lists a directory whatever its mode,
 * and CI's PHPUnit job runs as root, so no directory on the disk can stand in for it.
 */
final class UnlistableDirectory
{
    /** @var resource|null set by PHP */
    public $context;

    /** @return array{mode: int} */
    public function url_stat(string $path, int $flags): array
    {
        return ['mode' => 0o040755];
    }

    public function dir_opendir(string $path, int $options): bool
    {
        return false;
    }
}
