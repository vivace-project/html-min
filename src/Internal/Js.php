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
 * Removes indentation, trailing whitespace, blank lines and optionally comments from JavaScript.
 *
 * Every line break is kept, so automatic semicolon insertion and // comments behave exactly as before.
 * What has to be known is whether a position is code or inside a string, template literal, regex or
 * comment; a small lexer answers that. Telling a regex literal from a division needs a heuristic, so
 * whenever the lexer ends up in an inconsistent state it returns null and the caller keeps the code.
 *
 * @internal
 */
final class Js
{
    /** Keywords after which a "/" starts a regular expression literal. */
    private const REGEX_AFTER_KEYWORD = [
        'return' => true, 'typeof' => true, 'instanceof' => true, 'in' => true, 'of' => true, 'new' => true,
        'delete' => true, 'void' => true, 'throw' => true, 'case' => true, 'do' => true, 'else' => true,
        'yield' => true, 'await' => true,
    ];

    private const LINE_WS = " \t\f\v";

    public static function trimLines(string $js, bool $removeComments = false): ?string
    {
        // Without template literals and line continuations no line can start inside a literal.
        if (!$removeComments && !str_contains($js, '`') && 0 === preg_match('/\\\\\r?\n/', $js)) {
            return self::trimAllLines($js);
        }

        return self::lex($js, $removeComments);
    }

    /** JSON strings cannot contain raw line breaks, so every line start is outside a string. */
    public static function trimJsonLines(string $json): ?string
    {
        return self::trimAllLines($json);
    }

    private static function trimAllLines(string $code): ?string
    {
        $code = preg_replace(['/[ \t\f\x0B\r]+$/m', '/^[ \t\f\x0B]+/m', '/\n{2,}/'], ['', '', "\n"], $code);

        return null === $code ? null : trim($code, " \t\n\r\f\v");
    }

    private static function lex(string $s, bool $removeComments): ?string
    {
        $n = \strlen($s);
        $i = 0;
        $out = '';
        $depth = 0;          // curly brace depth
        $templates = [];     // depths at which a ${ ... } of a template literal was opened
        $inTemplate = false;
        $lineStart = true;
        $prev = '';          // last significant character of code ('' = start)
        $prevWord = '';      // identifier/keyword that ends at $prev

        while ($i < $n) {
            if ($inTemplate) {
                $k = strcspn($s, '`\\$', $i);
                $out .= substr($s, $i, $k);
                $i += $k;
                if ($i >= $n) {
                    return null;
                }
                $c = $s[$i];
                if ('\\' === $c) {
                    $out .= substr($s, $i, 2);
                    $i += 2;
                } elseif ('`' === $c) {
                    $out .= '`';
                    ++$i;
                    $inTemplate = false;
                    $prev = 'a';
                    $prevWord = '';
                } elseif (($s[$i + 1] ?? '') === '{') {
                    $out .= '${';
                    $i += 2;
                    $templates[] = ++$depth;
                    $inTemplate = false;
                    $prev = '{';
                    $prevWord = '';
                } else {
                    $out .= '$';
                    ++$i;
                }

                continue;
            }

            if ($lineStart) {
                $i += strspn($s, self::LINE_WS."\r\n", $i); // indentation and blank lines
                $lineStart = false;

                continue;
            }

            $k = strcspn($s, "'\"`/\r\n{}", $i);
            if ($k > 0) {
                $chunk = substr($s, $i, $k);
                if (' ' === $chunk[0] && str_ends_with($out, ' ')) {
                    $chunk = ltrim($chunk, ' '); // after a removed comment
                }
                $out .= $chunk;
                $i += $k;
                $significant = rtrim($chunk, self::LINE_WS);
                if ('' !== $significant) {
                    $prev = $significant[-1];
                    $prevWord = 1 === preg_match('/[A-Za-z_$][\w$]*$/', $significant, $m) ? $m[0] : '';
                }
                if ($i >= $n) {
                    break;
                }
            }

            $c = $s[$i];
            if ("\n" === $c || "\r" === $c) {
                self::newline($out);
                ++$i;
                $lineStart = true;
            } elseif ('"' === $c || "'" === $c) {
                $end = self::stringEnd($s, $i, $n);
                if (null === $end) {
                    return null;
                }
                $out .= substr($s, $i, $end - $i);
                $i = $end;
                $prev = 'a';
                $prevWord = '';
            } elseif ('`' === $c) {
                $out .= '`';
                ++$i;
                $inTemplate = true;
            } elseif ('{' === $c) {
                $out .= '{';
                ++$i;
                ++$depth;
                $prev = '{';
                $prevWord = '';
            } elseif ('}' === $c) {
                $out .= '}';
                ++$i;
                if ([] !== $templates && $templates[\count($templates) - 1] === $depth) {
                    array_pop($templates);
                    --$depth;
                    $inTemplate = true;
                } else {
                    if (--$depth < 0) {
                        return null;
                    }
                    $prev = '}';
                    $prevWord = '';
                }
            } else { // "/"
                $next = $s[$i + 1] ?? '';
                if ('/' === $next) {
                    $k = strcspn($s, "\r\n", $i);
                    $directive = ($s[$i + 2] ?? '') === '#' || ($s[$i + 2] ?? '') === '@'; // sourceMappingURL & co.
                    if (!$removeComments || $directive) {
                        $out .= substr($s, $i, $k);
                    }
                    $i += $k;
                } elseif ('*' === $next) {
                    $end = strpos($s, '*/', $i + 2);
                    if (false === $end) {
                        return null;
                    }
                    $comment = substr($s, $i, $end + 2 - $i);
                    $i = $end + 2;
                    if (!$removeComments || ($comment[2] ?? '') === '!') { // "/*! ... */" (licenses) are kept
                        $out .= preg_replace('/\r?\n[ \t\f\x0B]*/', "\n", $comment) ?? $comment;
                    } elseif (false !== strpbrk($comment, "\r\n")) {
                        self::newline($out); // a multi-line comment is a line terminator for ASI
                        $lineStart = true;
                    } elseif ('' === $out || "\n" === $out[-1]) {
                        $lineStart = true; // the comment opened the line: skip what indents the rest
                    } elseif (self::joins($out[-1], $s[$i] ?? ' ')) {
                        $out .= ' ';     // a comment separates tokens: a/**/b must not become ab
                    }
                } elseif (($end = self::regexEnd($s, $i, $n, $prev, $prevWord)) !== null) {
                    $out .= substr($s, $i, $end - $i);
                    $i = $end;
                    $prev = 'a';
                    $prevWord = '';
                } else {
                    $out .= '/';
                    ++$i;
                    $prev = '/';
                    $prevWord = '';
                }
            }
        }

        if ($inTemplate || [] !== $templates || 0 !== $depth) {
            return null;
        }

        return trim($out, " \t\n\r\f\v");
    }

    /** Whether two characters would merge into one token without the comment between them. */
    private static function joins(string $prev, string $next): bool
    {
        $separates = " \t\r\n(){}[];,:?=<>!&|^~*%\"'`";

        return !str_contains($separates, $prev) && !str_contains($separates, $next);
    }

    /** Ends a line of code: no trailing whitespace, no blank lines. */
    private static function newline(string &$out): void
    {
        $out = rtrim($out, self::LINE_WS);
        if ('' !== $out && "\n" !== $out[-1]) {
            $out .= "\n";
        }
    }

    /** Position after the closing quote, or null if the literal is not terminated on its line. */
    private static function stringEnd(string $s, int $i, int $n): ?int
    {
        $quote = $s[$i];
        $j = $i + 1;
        while (true) {
            $j += strcspn($s, $quote."\\\r\n", $j);
            if ($j >= $n) {
                return null;
            }
            $d = $s[$j];
            if ('\\' === $d) {
                $j += ($s[$j + 1] ?? '') === "\r" && ($s[$j + 2] ?? '') === "\n" ? 3 : 2;

                continue;
            }
            if ($d === $quote) {
                return $j + 1;
            }

            return null; // raw line break in a string literal: not code we understand
        }
    }

    /** Position after a regex literal starting at $i, or null if the "/" is a division. */
    private static function regexEnd(string $s, int $i, int $n, string $prev, string $prevWord): ?int
    {
        $isOperand = '' !== $prev && (ctype_alnum($prev) || '_' === $prev || '$' === $prev || \ord($prev) > 127);
        if ($isOperand ? !isset(self::REGEX_AFTER_KEYWORD[$prevWord]) : (')' === $prev || ']' === $prev || '}' === $prev)) {
            return null;
        }
        $inClass = false;
        for ($j = $i + 1; $j < $n; ++$j) {
            $d = $s[$j];
            if ("\n" === $d || "\r" === $d) {
                return null; // regex literals never span lines: it was a division
            }
            if ('\\' === $d) {
                ++$j;
            } elseif ($inClass) {
                $inClass = ']' !== $d;
            } elseif ('[' === $d) {
                $inClass = true;
            } elseif ('/' === $d) {
                return $j + 1 + strspn($s, 'dgimsuvy', $j + 1);
            }
        }

        return null;
    }
}
