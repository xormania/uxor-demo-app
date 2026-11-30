<?php

namespace App\Tests\Command;

use App\Command\ExportStaticCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The static export's rewriting of a page's forms (ExportStaticCommand::rewrite()), on markup a browser reads as a
 * form but which is written otherwise than the app writes it. The rewrite either makes each form of the page a dialog
 * form without its CSRF field, keeping every form, or fails the export naming the page (a RuntimeException, which the
 * command lets through, as ExportStaticCommandTest shows for a page that answers otherwise): it never saves the page
 * with a form that can submit.
 */
final class ExportStaticFormRewriteTest extends TestCase
{
    /** @return iterable<string, array{string}> a page's body */
    public static function forms(): iterable
    {
        $fields = '<input type="email" name="_username" required><button type="submit">Sign in</button>';

        yield 'a form without a method' => ['<form>'.$fields.'</form>'];
        yield 'a form whose method is single-quoted' => ["<form method='post'>".$fields.'</form>'];
        yield 'a form in capitals, unquoted, its tag across lines' => ["<FORM\n    METHOD=POST\n    name=login>".$fields.'</FORM>'];
        yield 'a form whose tag holds a ">" in a quoted value' => ['<form data-note="a > b" method="post">'.$fields.'</form>'];
        yield 'a CSRF field, unquoted, its attributes in another order' => ['<form method="post">'.$fields.'<input value=csrf-token data-controller=csrf-protection name=registration[_token] type=hidden></form>'];
        yield 'a CSRF field outside its form, tied to it by form=' => ['<form method="post" id="sign-in">'.$fields.'</form><input type="hidden" form="sign-in" name="_csrf_token" value="csrf-token">'];
    }

    #[DataProvider('forms')]
    public function testAFormIsRewrittenOrTheExportFailsNamingThePage(string $body): void
    {
        self::assertTrue(class_exists(ExportStaticCommand::class), 'the static export command exists');
        try {
            $html = ExportStaticCommand::rewrite('<!DOCTYPE html><html><head><title>x</title></head><body>'.$body.'</body></html>', '/uxor-demo-app', '/login');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('/login', $exception->getMessage(), 'the export fails naming the page');

            return;
        }

        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $faults = [];
        foreach ($document->querySelectorAll('form') as $i => $form) {
            $method = $form->getAttribute('method');
            if (null === $method || 'dialog' !== strtolower($method)) {
                $faults[] = \sprintf('form %d has %s', $i + 1, null === $method ? 'no method, so it gets' : 'method '.$method);
            }
        }
        foreach ($document->querySelectorAll('input') as $input) {
            if (\in_array('csrf-protection', preg_split('/\s+/', trim((string) $input->getAttribute('data-controller'))), true) || '_csrf_token' === $input->getAttribute('name')) {
                $faults[] = 'a CSRF field is left: '.$input->getAttribute('name');
            }
        }
        $kept = \count($document->querySelectorAll('form'));
        self::assertSame(1, $kept, 'the page keeps its form');
        self::assertSame([], $faults, 'an exported form can submit: the export saved the page without failing');
    }
}
