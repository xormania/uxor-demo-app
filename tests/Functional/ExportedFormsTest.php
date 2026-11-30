<?php

namespace App\Tests\Functional;

use App\Command\ExportStaticCommand;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;

/**
 * The forms of the static tour's pages. A static host answers no form: a form that submits sends a request the host
 * cannot serve, and the visitor gets an error page, while the notice says the forms do not submit. So the export makes
 * every form a dialog form, which outside a dialog submits nothing, and drops each CSRF field, whose controller sets a
 * cookie when its form is submitted; it changes nothing else of a form.
 *
 * The tour is exported once for the class, by the export command, through the app's kernel; only the compiled assets
 * are fixtures (an empty manifest), since the forms do not depend on them. The kernel is wrapped to keep each page as
 * the app rendered it for the export, before the export rewrote it. Each test reads every page the export wrote, so a
 * page without a form passes and a page added later is covered.
 */
final class ExportedFormsTest extends KernelTestCase
{
    private const BASE = '/uxor-demo-app';

    private static ?string $root = null;
    /** How the export ended: empty when it wrote the tour, otherwise why it did not. */
    private static string $failure = '';
    /** @var array<string, string> each page the app rendered for the export, by the file the export saves it as */
    private static array $rendered = [];

    public static function tearDownAfterClass(): void
    {
        if (null !== self::$root) {
            (new Filesystem())->remove(self::$root);
            self::$root = null;
        }
        parent::tearDownAfterClass();
    }

    /**
     * Every form of every exported page is a dialog form (its method dialog, in any case; a missing method is get),
     * and no element has a formmethod or formaction, which would submit it otherwise.
     */
    public function testEveryExportedFormIsADialogForm(): void
    {
        $faults = [];
        foreach (self::pages() as $file => $document) {
            foreach ($document->querySelectorAll('form') as $i => $form) {
                $method = $form->getAttribute('method');
                if (null === $method || 'dialog' !== strtolower($method)) {
                    $faults[] = \sprintf('%s: form %d (%s) has %s', $file, $i + 1, self::describe($form), null === $method ? 'no method, so it gets' : 'method '.$method);
                }
            }
            foreach ($document->querySelectorAll('[formmethod], [formaction]') as $element) {
                $faults[] = \sprintf('%s: %s has %s', $file, self::describe($element), $element->hasAttribute('formmethod') ? 'formmethod '.$element->getAttribute('formmethod') : 'formaction '.$element->getAttribute('formaction'));
            }
        }

        self::assertSame([], $faults, 'an exported form can submit');
    }

    /**
     * No exported page holds a CSRF field: an input carrying the csrf-protection controller or named _csrf_token,
     * inside a form or tied to one by form=.
     */
    public function testNoExportedPageKeepsACsrfField(): void
    {
        $faults = [];
        foreach (self::pages() as $file => $document) {
            foreach (self::csrfFields($document) as $field) {
                $faults[] = \sprintf('%s: %s', $file, self::describe($field));
            }
        }

        self::assertSame([], $faults, 'an exported form can submit: its CSRF field\'s controller sets a cookie when it is submitted');
    }

    /**
     * The export changes each form's method to dialog and drops each CSRF field, and nothing else of a form: each
     * exported page holds the forms the app rendered for it, in the same order, each with the same elements, attributes
     * and text. The forms are compared as parsed, with their attributes sorted and runs of white space between and in
     * text taken as one space, so that how the markup is written does not count where a browser reads it the same.
     */
    public function testTheExportChangesOnlyEachFormsMethodAndCsrfField(): void
    {
        $expected = [];
        $actual = [];
        $forms = 0;
        foreach (self::pages() as $file => $document) {
            self::assertArrayHasKey($file, self::$rendered, $file.': a page the app rendered for the export');
            $app = \Dom\HTMLDocument::createFromString(self::$rendered[$file], LIBXML_NOERROR);
            foreach (self::csrfFields($app) as $field) {
                $field->remove();
            }
            foreach ($app->querySelectorAll('form') as $form) {
                $form->setAttribute('method', 'dialog');
                $expected[$file][] = self::canonical($form);
                ++$forms;
            }
            foreach ($document->querySelectorAll('form') as $form) {
                $actual[$file][] = self::canonical($form);
            }
        }

        self::assertGreaterThan(0, $forms, 'the app renders forms on the tour\'s pages');
        self::assertSame($expected, $actual, 'an exported form can submit, or the export changed more of it than its method and CSRF field');
    }

    /** @return array<string, \Dom\HTMLDocument> every page the export wrote, by its file in the export */
    private static function pages(): array
    {
        $tour = self::tour();
        $pages = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tour, \FilesystemIterator::SKIP_DOTS)) as $path => $info) {
            if (str_ends_with($path, '.html')) {
                $pages[substr($path, \strlen($tour) + 1)] = \Dom\HTMLDocument::createFromString((new Filesystem())->readFile($path), LIBXML_NOERROR);
            }
        }
        ksort($pages);
        self::assertGreaterThanOrEqual(9, \count($pages), 'the export wrote the tour\'s nine pages');
        self::assertSame(array_keys(self::$rendered), array_keys($pages), 'the export wrote each page the app rendered for it, and no other');

        return $pages;
    }

    /**
     * The exported tour's directory: exported on the first call, by the command, with the app's kernel. An export
     * that fails fails each test with its reason.
     */
    private static function tour(): string
    {
        if (null === self::$root) {
            self::$root = sys_get_temp_dir().'/app-exported-forms-'.bin2hex(random_bytes(8));
            self::$failure = self::export(self::$root);
        }
        self::assertSame('', self::$failure, 'the export of the tour');

        return self::$root.'/tour';
    }

    /** @return string empty when the export wrote the tour to $root/tour, otherwise why it did not */
    private static function export(string $root): string
    {
        if (!class_exists(ExportStaticCommand::class)) {
            return 'the static export command does not exist';
        }
        $files = new Filesystem();
        foreach (['manifest.json' => '{}', 'entrypoint.app.json' => '{}', 'importmap.json' => '{}'] as $file => $content) {
            $files->dumpFile($root.'/app/public/assets/'.$file, $content);
        }
        $container = static::getContainer();
        $kernel = new class($container->get('http_kernel')) implements HttpKernelInterface, TerminableInterface {
            /** @var array<string, string> */
            public array $rendered = [];

            public function __construct(private readonly HttpKernelInterface $kernel)
            {
            }

            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                $response = $this->kernel->handle($request, $type, $catch);
                if (self::MAIN_REQUEST === $type) {
                    $path = trim($request->getPathInfo(), '/');
                    $this->rendered['' === $path ? 'index.html' : $path.'/index.html'] = (string) $response->getContent();
                }

                return $response;
            }

            public function terminate(Request $request, Response $response): void
            {
                if ($this->kernel instanceof TerminableInterface) {
                    $this->kernel->terminate($request, $response);
                }
            }
        };
        $imports = self::createStub(ImportMapGenerator::class);
        $imports->method('getEntrypointNames')->willReturn(['app']);
        $export = new ExportStaticCommand(
            importMap: $imports,
            httpKernel: $kernel,
            servicesResetter: $container->get('services_resetter'),
            projectDir: $root.'/app',
        );
        $output = new BufferedOutput();
        try {
            $status = $export(new SymfonyStyle(new ArrayInput([]), $output), $root.'/tour', self::BASE);
        } catch (\Throwable $exception) {
            return \sprintf('%s: %s', $exception::class, $exception->getMessage());
        }
        self::$rendered = $kernel->rendered;
        ksort(self::$rendered);

        return Command::SUCCESS === $status ? '' : \sprintf('status %d: %s', $status, trim($output->fetch()));
    }

    /**
     * The page's CSRF fields: each input carrying the csrf-protection controller or named _csrf_token.
     *
     * @return list<\Dom\Element>
     */
    private static function csrfFields(\Dom\HTMLDocument $document): array
    {
        $fields = [];
        foreach ($document->querySelectorAll('input') as $input) {
            if (\in_array('csrf-protection', preg_split('/\s+/', trim((string) $input->getAttribute('data-controller'))), true) || '_csrf_token' === $input->getAttribute('name')) {
                $fields[] = $input;
            }
        }

        return $fields;
    }

    /** An element, by its tag and the attributes that name it. */
    private static function describe(\Dom\Element $element): string
    {
        $names = [];
        foreach (['id', 'name', 'type', 'data-controller'] as $attribute) {
            if ($element->hasAttribute($attribute)) {
                $names[] = $attribute.'="'.$element->getAttribute($attribute).'"';
            }
        }

        return '<'.strtolower($element->tagName).('' === implode(' ', $names) ? '' : ' '.implode(' ', $names)).'>';
    }

    /** An element as markup with its attributes sorted, its comments kept, and white space in its text as one space. */
    private static function canonical(\Dom\Node $node): string
    {
        if ($node instanceof \Dom\Element) {
            $attributes = [];
            foreach ($node->attributes as $attribute) {
                $attributes[$attribute->name] = $attribute->value;
            }
            ksort($attributes);
            $markup = '<'.strtolower($node->tagName);
            foreach ($attributes as $name => $value) {
                $markup .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES).'"';
            }
            $children = '';
            $text = '';
            foreach ($node->childNodes as $child) {
                if ($child instanceof \Dom\Text) {
                    $text .= $child->data;
                    continue;
                }
                $children .= self::text($text).self::canonical($child);
                $text = '';
            }

            return $markup.'>'.$children.self::text($text).'</'.strtolower($node->tagName).'>';
        }
        if ($node instanceof \Dom\Comment) {
            return '<!--'.$node->data.'-->';
        }

        return '';
    }

    /** Text with each run of white space as one space, and nothing for text that is only white space. */
    private static function text(string $text): string
    {
        $text = (string) preg_replace('/\s+/', ' ', $text);

        return '' === trim($text) ? '' : htmlspecialchars($text, ENT_NOQUOTES);
    }
}
