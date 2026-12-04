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
use Vivace\HtmlMin\Internal\Js;

final class JsTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: ?string}> */
    public static function trimmed(): iterable
    {
        yield 'indentation and blank lines' => ["\n    a();\n\n\n    if (b) {\n        c();   \n    }\n", "a();\nif (b) {\nc();\n}"];
        yield 'regex with a quote' => ["var re = /\"/;\n    var s = \"a\";\n    `x`", "var re = /\"/;\nvar s = \"a\";\n`x`"];
        yield 'regex with a backtick' => ["var re = /`/;\n    y()", "var re = /`/;\ny()"];
        yield 'regex with a slash in a class' => ["var re = /[/`]/g;\n    z(`a`)", "var re = /[/`]/g;\nz(`a`)"];
        yield 'division is no regex' => ["a = b / c / `d`;\n    e()", "a = b / c / `d`;\ne()"];
        yield 'regex after keyword' => ["return /`/.test(s)\n    x", "return /`/.test(s)\nx"];
        yield 'template literal keeps its lines' => ["const t = `\n        a\n    b`;\n    c()", "const t = `\n        a\n    b`;\nc()"];
        // single quotes: "${" would be PHP interpolation
        yield 'nested template literals' => ['const t = `a${ `b${c}` }d'."\n    e`;\n    f()", 'const t = `a${ `b${c}` }d'."\n    e`;\nf()"];
        yield 'brace in a string inside an expression' => ['`${ \'}\' }'."\n  x`;\n  y", '`${ \'}\' }'."\n  x`;\ny"];
        yield 'line continuation in a string' => ["var s = 'a\\\n    b';\n    c(`x`)", "var s = 'a\\\n    b';\nc(`x`)"];
        yield 'unterminated template literal' => ['var t = `abc', null];
        yield 'unbalanced braces' => ["`x`; }\n", null];
    }

    #[DataProvider('trimmed')]
    public function testTrimLines(string $js, ?string $expected): void
    {
        self::assertSame($expected, Js::trimLines($js));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function withoutComments(): iterable
    {
        yield 'line comments' => ["// a\nx(); // b\n", 'x();'];
        yield 'block comment on its own line' => ["/* a\n   b */\n    y()", 'y()'];
        yield 'block comment between tokens' => ['a = 1 /* x */ + 2', 'a = 1 + 2'];
        yield 'block comment would join tokens' => ['a/**/b', 'a b'];
        yield 'block comment next to punctuation' => ['f(/* x */1)', 'f(1)'];
        yield 'multi-line comment ends the line (ASI)' => ["return /*\n*/ x", "return\nx"];
        yield 'license comment stays' => ["/*! MIT */\nx()", "/*! MIT */\nx()"];
        yield 'source map directive stays' => ["x()\n//# sourceMappingURL=a.map", "x()\n//# sourceMappingURL=a.map"];
        yield 'comment-like text in strings' => ["var s = '// no', t = \"/* no */\"; // yes", "var s = '// no', t = \"/* no */\";"];
        yield 'comment-like text in templates' => ['var t = `// no /* no */`; // yes', 'var t = `// no /* no */`;'];
        yield 'comment-like text in regex' => ['var r = /[/]\/\//g; // yes', 'var r = /[/]\/\//g;'];
        yield 'division followed by comment' => ['(a) / 2 / (b) // c', '(a) / 2 / (b)'];
    }

    #[DataProvider('withoutComments')]
    public function testRemoveComments(string $js, string $expected): void
    {
        self::assertSame($expected, Js::trimLines($js, true));
    }

    public function testJson(): void
    {
        self::assertSame("{\n\"a\": \"b  c\",\n\"d\": [1, 2]\n}", Js::trimJsonLines("\n  {\n    \"a\": \"b  c\",\n\n    \"d\": [1, 2]\n  }\n"));
    }

    public function testSyntaxIsStillValid(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ('' === $node) {
            self::markTestSkipped('node is not available');
        }
        $source = (string) file_get_contents(__DIR__.'/fixtures/script.js');
        foreach ([false, true] as $removeComments) {
            $out = Js::trimLines($source, $removeComments);
            self::assertNotNull($out);
            $file = tempnam(sys_get_temp_dir(), 'js');
            file_put_contents($file.'.js', $out);
            exec(escapeshellarg($node).' '.escapeshellarg($file.'.js').' 2>&1', $output, $code);
            unlink($file);
            unlink($file.'.js');
            self::assertSame(0, $code, implode("\n", $output));
            self::assertSame(['ok'], $output);
            $output = [];
        }
    }
}
