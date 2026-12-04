<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Internal;

/**
 * Minifies whitespace and comments in CSS. Strings and url() tokens are kept byte for byte,
 * so `content: "a  b"` and similar can't change.
 *
 * @internal
 */
final class Css
{
    private const PROTECTED = '~("(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|/\*.*?\*/|url\(\s*+[^)"\']*+\))~s';

    /** Placeholder for a removed comment until its neighbours are known. */
    private const GAP = "\x01";

    public static function minify(string $css, bool $keepLineBreaks, bool $removeComments): ?string
    {
        $parts = preg_split(self::PROTECTED, $css, -1, \PREG_SPLIT_DELIM_CAPTURE);
        if (false === $parts) {
            return null;
        }

        /** @var list<array{0: bool, 1: string}> $segments [is code, text] */
        $segments = [];
        foreach ($parts as $k => $part) {
            $isCode = 0 === $k % 2;
            if (!$isCode && $removeComments && str_starts_with($part, '/*') && !str_starts_with($part, '/*!')) {
                [$isCode, $part] = [true, self::GAP]; // "/*! ... */" (licenses) are kept
            }
            if ('' === $part) {
                continue;
            }
            $last = \count($segments) - 1;
            if ($isCode && $last >= 0 && $segments[$last][0]) {
                $segments[$last][1] .= $part;
            } else {
                $segments[] = [$isCode, $part];
            }
        }

        foreach ($segments as $k => [$isCode, $text]) {
            if (!$isCode) {
                continue;
            }
            $text = $keepLineBreaks
                ? preg_replace(['/[ \t\f]*[\r\n][ \t\r\n\f]*/', '/[ \t\f]{2,}|[\t\f]/'], ["\n", ' '], $text)
                : preg_replace('/[ \t\r\n\f]+/', ' ', $text);
            if (null === $text) {
                return null;
            }
            $segments[$k][1] = $text;
        }

        $count = \count($segments);
        foreach ($segments as $k => [$isCode, $text]) {
            if (!$isCode || !str_contains($text, self::GAP)) {
                continue;
            }
            $before = $k > 0 ? substr($segments[$k - 1][1], -1) : '';
            $after = $k + 1 < $count ? $segments[$k + 1][1][0] : '';
            $text = preg_replace_callback(
                '/([ \n]?)\x01+([ \n]?)/',
                static function (array $m) use ($text, $before, $after): string {
                    [$match, $offset] = $m[0];
                    if ('' !== $m[1][0] || '' !== $m[2][0]) {
                        return "\n" === $m[1][0] || "\n" === $m[2][0] ? "\n" : ' ';
                    }
                    $prev = $offset > 0 ? $text[$offset - 1] : $before;
                    $next = $text[$offset + \strlen($match)] ?? $after;

                    // a comment separates tokens: keep an empty one where they would merge (1px/**/2px)
                    return (self::joins($prev) && self::joins($next)) || '/' === $prev || '*' === $next ? '/**/' : '';
                },
                $text,
                -1,
                $replacements,
                \PREG_OFFSET_CAPTURE
            );
            if (null === $text) {
                return null;
            }
            $segments[$k][1] = $text;
        }

        return trim(implode('', array_column($segments, 1)), Html::WS);
    }

    private static function joins(string $c): bool
    {
        return '' !== $c && (ctype_alnum($c) || str_contains('-_.%#@\\+', $c) || \ord($c) > 127);
    }
}
