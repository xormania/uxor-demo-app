<?php

declare(strict_types=1);

namespace App\Command;

/**
 * The forms of a page of the static tour. A static host answers no form, so each form becomes a dialog form, which
 * outside a dialog validates and fires its submit event but sends nothing, and each CSRF field goes, since its
 * controller sets a cookie when its form is submitted and no server reads it. Nothing else of the page changes: the
 * markup is edited where it stands, not parsed and written again.
 *
 * Every form and CSRF field is covered by rule, so a page added later needs no change here. A page the edit leaves
 * with a form that can submit, as markup written in some way it does not read, fails the export naming the page
 * (StaticTourFormCheck) instead of being saved.
 */
final class StaticTourForms
{
    /**
     * A comment, or an element whose text holds no tags (script, style, textarea, title), each kept as it is; or a
     * form or input start tag, whose attributes (group 3) may hold a ">" in a quoted value.
     */
    private const string TAGS = '~<!--.*?-->|<(script|style|textarea|title)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</\1\s*>|<(form|input)(?=[\s/>])((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~is';

    /** An attribute in a start tag: what separates it from the one before, then its name and its value as written. */
    private const string ATTRIBUTE = '~([\s/]*)(([^\s"\'>/=]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]*))?)~';

    /** The page with each form a dialog form and no CSRF field; or, when that cannot be done, the export fails. */
    public static function rewrite(string $html, string $path): string
    {
        $rewritten = preg_replace_callback(self::TAGS, self::tag(...), $html) ?? throw new \RuntimeException(\sprintf(
            'The static export could not rewrite the forms on %s: %s.',
            $path,
            preg_last_error_msg(),
        ));

        $fault = StaticTourFormCheck::fault($html, $rewritten);
        if (null !== $fault) {
            throw new \RuntimeException(\sprintf(
                'The static export could not stop a form submitting on %s: %s.',
                $path,
                $fault,
            ));
        }

        return $rewritten;
    }

    /** @param array<array-key, string> $match a match of TAGS */
    private static function tag(array $match): string
    {
        $name = strtolower($match[2] ?? '');
        if ('' === $name) {
            return $match[0];
        }

        $attributes = self::attributes($match[3] ?? '');
        if ('input' === $name) {
            $controller = $attributes['data-controller']['value'] ?? '';

            return StaticTourFormCheck::isCsrfField($controller, $attributes['name']['value'] ?? null) ? '' : $match[0];
        }

        // After "<form": a method replaced where it stands, or one added
        $method = $attributes['method'] ?? null;
        if (null === $method) {
            return substr_replace($match[0], replace: ' method="dialog"', offset: 5, length: 0);
        }

        return substr_replace(
            $match[0],
            replace: 'method="dialog"',
            offset: 5 + $method['offset'],
            length: \strlen($method['markup']),
        );
    }

    /**
     * Each attribute of a start tag by its name in lower case, the first where a name is given twice, as a browser
     * reads them: its value, unquoted and with its character references read, and where its markup stands.
     *
     * @return array<string, array{value: string, offset: int, markup: string}>
     */
    private static function attributes(string $markup): array
    {
        $matches = [];
        preg_match_all(self::ATTRIBUTE, $markup, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);

        $attributes = [];
        foreach ($matches as $match) {
            $value = $match[4][0] ?? '';
            $attributes[strtolower($match[3][0])] ??= [
                'value' => html_entity_decode(trim($value, characters: '"\''), \ENT_QUOTES | \ENT_HTML5),
                'offset' => (int) $match[2][1],
                'markup' => $match[2][0],
            ];
        }

        return $attributes;
    }
}
