<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vivace\HtmlMin\Internal\Css;

final class CssTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string, 2?: bool}> */
    public static function cases(): iterable
    {
        yield 'whitespace' => ["\n  a  >  b {\n    color:  red;\n  }\n", 'a > b { color: red; }'];
        yield 'strings stay' => ['a::after { content: "x  /* y */  z" }', 'a::after { content: "x  /* y */  z" }'];
        yield 'escaped quotes in strings' => ["a { content: 'it\\'s  ok' }", "a { content: 'it\\'s  ok' }"];
        yield 'unquoted url stays' => ['a { background: url(/a  b.png) }', 'a { background: url(/a  b.png) }'];
        yield 'comments are removed' => ["/* header */\na { b: c } /* x */ d { e: f }", 'a { b: c } d { e: f }'];
        yield 'comment next to punctuation' => ['a{b:c}/* x */d{e:f}', 'a{b:c}d{e:f}'];
        yield 'comment between tokens is kept empty' => ['a { margin: 1px/* x */2px }', 'a { margin: 1px/**/2px }'];
        yield 'license comments stay' => ['/*! MIT */ a {}', '/*! MIT */ a {}'];
        yield 'comments kept on request' => ['/* x */ a {}', '/* x */ a {}', false];
    }

    #[DataProvider('cases')]
    public function testMinify(string $css, string $expected, bool $removeComments = true): void
    {
        self::assertSame($expected, Css::minify($css, false, $removeComments));
    }

    public function testKeepLineBreaks(): void
    {
        self::assertSame("a {\ncolor: red;\n}\nb {}", Css::minify("  a {\n    color:  red;\n  }\n\n  /* x */\n  b {}\n", true, true));
    }
}
