<?php

declare(strict_types=1);

namespace App\Command;

/**
 * Whether a page of the static tour, as StaticTourForms left it, can still submit a form, read as a browser reads the
 * page: a form that is not a dialog form, an element whose formmethod or formaction would submit its form otherwise,
 * or a CSRF field left. And whether the edit kept every form, and every input but the CSRF fields.
 */
final class StaticTourFormCheck
{
    /**
     * A CSRF field: an input carrying the csrf-protection controller, or named _csrf_token, which is what the CSRF
     * controller looks for in a form's elements.
     */
    public static function isCsrfField(string $controller, ?string $name): bool
    {
        $controllers = explode(
            separator: ' ',
            string: (string) preg_replace('~\s+~', replacement: ' ', subject: trim($controller)),
        );

        return \in_array('csrf-protection', $controllers, strict: true) || '_csrf_token' === $name;
    }

    /** What the edit from $before to $after left that can submit, or lost; null when nothing. */
    public static function fault(string $before, string $after): ?string
    {
        $app = \Dom\HTMLDocument::createFromString($before, \LIBXML_NOERROR);
        $page = \Dom\HTMLDocument::createFromString($after, \LIBXML_NOERROR);
        $inputs = \count(self::elements($app, selector: 'input')) - self::csrfFields($app);

        return match (true) {
            null !== ($fault = self::formFault($page)) => $fault,
            0 !== self::csrfFields($page) => 'a CSRF field is left',
            null !== $page->querySelector('[formmethod], [formaction]') => 'an element has formmethod or formaction',
            \count(self::elements($page, selector: 'form')) !== \count(self::elements($app, selector: 'form'))
                => 'a form was lost',
            \count(self::elements($page, selector: 'input')) !== $inputs => 'an input other than a CSRF field was lost',
            default => null,
        };
    }

    /** The first form of the page that is not a dialog form, as its fault; null when every form is one. */
    private static function formFault(\Dom\HTMLDocument $page): ?string
    {
        foreach (self::elements($page, selector: 'form') as $form) {
            $method = $form->getAttribute('method');
            if (null === $method) {
                return 'a form has no method';
            }
            if ('dialog' !== strtolower($method)) {
                return 'a form has the method ' . $method;
            }
        }

        return null;
    }

    /** How many CSRF fields the page holds, wherever they are. */
    private static function csrfFields(\Dom\HTMLDocument $document): int
    {
        $fields = 0;
        foreach (self::elements($document, selector: 'input') as $input) {
            if (!self::isCsrfField((string) $input->getAttribute('data-controller'), $input->getAttribute('name'))) {
                continue;
            }

            ++$fields;
        }

        return $fields;
    }

    /** @return list<\Dom\Element> the page's elements that $selector selects */
    private static function elements(\Dom\HTMLDocument $document, string $selector): array
    {
        $elements = [];
        foreach ($document->querySelectorAll($selector) as $element) {
            if (!$element instanceof \Dom\Element) {
                continue;
            }

            $elements[] = $element;
        }

        return $elements;
    }
}
