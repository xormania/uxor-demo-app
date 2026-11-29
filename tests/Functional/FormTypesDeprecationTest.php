<?php

// Ported from xormania/uxor 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), demo/tests/Functional/FormTypesDeprecationTest.php.
// Changes: the provider first names the source's five app form types, then any other file of src/Form, so the
// provider is never empty; the source's check that each is a form type moves from the provider into the test, as its
// leading assertion, so a missing type fails an assertion rather than erroring the provider.

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormTypeInterface;

/**
 * Every form type of the demo builds, and gives its view, without a deprecation: a package update that deprecates an
 * option the demo passes (UX Dropzone's `attr.placeholder`) fails here, not only in a log. The deprecation is
 * triggered inside the vendor's option normalizer, which PHPUnit counts as indirect and this suite ignores
 * (`ignoreIndirectDeprecations`), so the test collects them itself.
 */
final class FormTypesDeprecationTest extends KernelTestCase
{
    /** @return iterable<string, array{string}> */
    public static function formTypes(): iterable
    {
        // the app's five form types, from the source, then every other file of src/Form: each must be a form type
        $names = ['LoginType', 'RegistrationType', 'ForgotPasswordType', 'ProfileType', 'NotificationsType'];
        foreach (glob(\dirname(__DIR__, 2).'/src/Form/*.php') ?: [] as $file) {
            $names[] = basename($file, '.php');
        }
        foreach (array_unique($names) as $name) {
            yield $name => ['App\\Form\\'.$name];
        }
    }

    /** @param string $class */
    #[DataProvider('formTypes')]
    public function testTheFormTypeBuildsWithoutADeprecation(string $class): void
    {
        self::assertTrue(class_exists($class) && is_subclass_of($class, FormTypeInterface::class), $class.' is a form type');

        $factory = static::getContainer()->get('form.factory');

        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED | \E_DEPRECATED);
        try {
            $factory->create($class)->createView();
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $deprecations, $class);
    }
}
