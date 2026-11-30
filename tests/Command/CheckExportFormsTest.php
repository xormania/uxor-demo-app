<?php

namespace App\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * bin/check-export, the check of an exported static tour, over an export that holds forms. It refuses, on each parsed
 * page, a form whose method is not dialog (a missing method included), any formmethod or formaction attribute, and any
 * CSRF field left (an input carrying the csrf-protection controller or named _csrf_token, wherever it is), each as a
 * problem of kind `form` naming the page; it passes an export whose forms are all dialog forms without CSRF fields.
 *
 * Each export is a fixture: the nine pages and the compiled assets' manifest, with links that pass the check, and one
 * or two pages holding a form, which plants one fault of its own.
 */
final class CheckExportFormsTest extends TestCase
{
    private const BASE = '/uxor-demo-app';
    private const PAGES = [
        'index.html', 'login/index.html', 'signup/index.html', 'forgot-password/index.html', 'settings/profile/index.html',
        'settings/notifications/index.html', 'settings/billing/index.html', 'blank/index.html', 'not-found/index.html',
    ];
    /** A form's fields as the app's forms have them: a label, an email input, a checkbox and a hidden field. */
    private const FIELDS = '<label for="email">Email</label><input type="email" id="email" name="profile[email]" value="bonnie@example.com" required>'
        .'<input type="checkbox" name="profile[terms]" value="1"><input type="hidden" name="profile[id]" value="7">';

    private Filesystem $files;
    private string $root;

    protected function setUp(): void
    {
        $this->files = new Filesystem();
        $this->root = sys_get_temp_dir().'/app-check-export-forms-'.bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        $this->files->remove($this->root);
    }

    /**
     * Each export: the bodies of its pages that hold a form, and the check's status and problems.
     *
     * @return iterable<string, array{array<string, string>, array{int, list<string>}}>
     */
    public static function exports(): iterable
    {
        $refused = static fn (string ...$pages): array => [1, array_map(static fn (string $page): string => 'form '.$page, $pages)];
        $submit = '<button type="submit">Save changes</button>';

        yield 'a form that posts' => [['login/index.html' => '<form method="post">'.self::FIELDS.$submit.'</form>'], $refused('login/index.html')];
        yield 'a form without a method, which gets' => [['signup/index.html' => '<form>'.self::FIELDS.$submit.'</form>'], $refused('signup/index.html')];
        yield 'a form whose method is get' => [['forgot-password/index.html' => '<form method="get">'.self::FIELDS.$submit.'</form>'], $refused('forgot-password/index.html')];
        yield 'a dialog form whose button has formmethod' => [
            ['settings/profile/index.html' => '<form method="dialog">'.self::FIELDS.'<button type="submit" formmethod="post">Save changes</button></form>'],
            $refused('settings/profile/index.html'),
        ];
        yield 'a dialog form whose button has formaction' => [
            ['settings/profile/index.html' => '<form method="dialog">'.self::FIELDS.'<button type="submit" formaction="'.self::BASE.'/settings/profile/">Save changes</button></form>'],
            $refused('settings/profile/index.html'),
        ];
        yield 'a button outside its dialog form, tied to it by form=, with formaction' => [
            ['settings/notifications/index.html' => '<form method="dialog" id="preferences">'.self::FIELDS.'</form><button type="submit" form="preferences" formaction="'.self::BASE.'/settings/notifications/">Save preferences</button>'],
            $refused('settings/notifications/index.html'),
        ];
        yield 'a CSRF field left, named _csrf_token' => [
            ['login/index.html' => '<form method="dialog">'.self::FIELDS.'<input type="hidden" name="_csrf_token" value="csrf-token">'.$submit.'</form>'],
            $refused('login/index.html'),
        ];
        yield 'a CSRF field left, carrying the csrf-protection controller' => [
            ['signup/index.html' => '<form method="dialog">'.self::FIELDS.'<input type="hidden" name="registration[_token]" data-controller="csrf-protection" value="csrf-token">'.$submit.'</form>'],
            $refused('signup/index.html'),
        ];
        yield 'a CSRF field left outside its dialog form, tied to it by form=' => [
            ['login/index.html' => '<form method="dialog" id="sign-in">'.self::FIELDS.$submit.'</form><input type="hidden" form="sign-in" name="_csrf_token" data-controller="csrf-protection" value="csrf-token">'],
            $refused('login/index.html'),
        ];
        yield 'forms that post on two pages' => [
            ['login/index.html' => '<form method="post">'.self::FIELDS.$submit.'</form>', 'settings/notifications/index.html' => '<form method="post">'.self::FIELDS.$submit.'</form>'],
            $refused('login/index.html', 'settings/notifications/index.html'),
        ];
        yield 'a clean export: dialog forms with their fields and buttons, and no CSRF field' => [
            [
                'login/index.html' => '<form method="dialog">'.self::FIELDS.$submit.'<button type="button">Show the password</button></form>',
                'settings/profile/index.html' => '<form name="profile" method="dialog">'.self::FIELDS.'<textarea name="profile[bio]"></textarea>'.$submit.'</form>',
            ],
            [0, []],
        ];
        yield 'a dialog form whose method is written in capitals' => [['login/index.html' => '<form method="DIALOG">'.self::FIELDS.$submit.'</form>'], [0, []]];
    }

    /**
     * @param array<string, string> $bodies
     * @param array{int, list<string>} $expected
     */
    #[DataProvider('exports')]
    public function testTheCheckRefusesAnExportedFormThatCanSubmit(array $bodies, array $expected): void
    {
        foreach (self::PAGES as $page) {
            $html = '<!DOCTYPE html><html><head><title>x</title></head><body><a href="'.self::BASE.'/login/">Sign in</a>'.($bodies[$page] ?? '').'</body></html>';
            $this->files->dumpFile($this->root.'/'.$page, $html);
        }
        $this->files->dumpFile($this->root.'/assets/manifest.json', '{}');

        self::assertSame($expected, self::check($this->root), 'an exported form can submit, and the check does not refuse it: its status and problems');
    }

    /**
     * The check's exit status and its problems, each as its kind and page, once each and sorted; under a bound of 30
     * seconds.
     *
     * @return array{int, list<string>}
     */
    private static function check(string $dir): array
    {
        $script = \dirname(__DIR__, 2).'/bin/check-export';
        $process = proc_open([PHP_BINARY, $script, '--base-path='.self::BASE, $dir], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process, 'bin/check-export starts');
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
        self::assertTrue($ended, 'bin/check-export ends within 30 seconds');
        self::assertSame('', $errors, 'bin/check-export writes no error');

        preg_match_all('/^  (\S+)  ([^:\s]+): /m', $output, $matches, PREG_SET_ORDER);
        $problems = array_values(array_unique(array_map(static fn (array $match): string => $match[1].' '.$match[2], $matches)));
        sort($problems);

        return [$status, $problems];
    }
}
