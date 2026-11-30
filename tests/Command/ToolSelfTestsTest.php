<?php

namespace App\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The self-tests of the app's PHP tools that no workflow runs: bin/check-export, the check of the static tour's export,
 * and bin/check-deployed, the check of its deployment. Each runs its own cases offline (check-deployed against fake
 * sites it serves on this machine's loopback), and each must pass all of them, so that a change to a tool's checks or
 * its arguments that breaks one of its cases fails here.
 *
 * Not here: bin/check-install's and bin/check-no-dev's self-tests, which CI runs as steps of their own jobs, and
 * bin/browser-tests', which reads the installed Playwright's version with Node, which the app's runtime does not have.
 */
final class ToolSelfTestsTest extends TestCase
{
    /** @return iterable<string, array{string, int}> each tool, and how many cases its self-test runs */
    public static function tools(): iterable
    {
        yield 'bin/check-export' => ['bin/check-export', 29];
        yield 'bin/check-deployed' => ['bin/check-deployed', 17];
    }

    #[DataProvider('tools')]
    public function testTheToolsSelfTestPassesEveryCase(string $tool, int $cases): void
    {
        [$status, $output, $errors] = self::selfTest(\dirname(__DIR__, 2).'/'.$tool);

        self::assertSame('', $errors, $tool.' --self-test writes no error');
        self::assertSame([0, \sprintf('PASS self-test: %d cases', $cases)], [$status, trim($output)], $tool.' --self-test passes each of its cases: its status and its verdict');
    }

    /**
     * The tool's self-test: its exit status, its standard output and its standard error; under a bound of 30 seconds.
     *
     * @return array{int, string, string}
     */
    private static function selfTest(string $script): array
    {
        $process = proc_open([PHP_BINARY, $script, '--self-test'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process, $script.' starts');
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        [$output, $errors] = ['', ''];
        for ($deadline = microtime(true) + 30; !feof($pipes[1]) && microtime(true) < $deadline; usleep(10_000)) {
            $output .= (string) stream_get_contents($pipes[1]);
            $errors .= (string) stream_get_contents($pipes[2]);
        }
        $ended = feof($pipes[1]);
        if (!$ended) {
            proc_terminate($process, 9);
        }
        $errors .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        self::assertTrue($ended, $script.' --self-test ends within 30 seconds');

        return [$status, $output, $errors];
    }
}
