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
use Vivace\HtmlMin\HtmlMin;
use Vivace\HtmlMin\Tests\Support\SemanticDiff;

final class HtmlMinTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> */
    public static function defaults(): iterable
    {
        // whitespace
        yield 'indentation between blocks' => ["<div>\n    <p>  a  </p>\n    <p>b</p>\n</div>", '<div><p>a</p><p>b</p></div>'];
        yield 'space between inline elements stays' => ['<p><b>Hallo</b> <i>Welt</i></p>', '<p><b>Hallo</b> <i>Welt</i></p>'];
        yield 'space stays at its position' => ['<p><b>Hallo </b>Welt</p>', '<p><b>Hallo </b>Welt</p>'];
        yield 'spaces next to inline tags stay' => ['<p>a <b> b </b> c</p>', '<p>a <b> b </b> c</p>'];
        // CSS can render content at any inline tag (icon fonts in an empty <i>, ::before, ::after)
        yield 'icon before text' => ["<a class=\"btn\">\n    <i class=\"fa fa-list\"></i>\n    Liste\n</a>", '<a class="btn"> <i class="fa fa-list"></i> Liste </a>'];
        yield 'icon after text' => ["<div>Weiter <i class=\"fa fa-arrow-right\"></i>\n</div>", '<div>Weiter <i class="fa fa-arrow-right"></i></div>'];
        yield 'icon in a button' => ['<button><i class="fa fa-save"></i> Speichern</button>', '<button><i class="fa fa-save"></i> Speichern</button>'];
        yield 'empty element between words' => ['<p>Text <span class="badge"></span> mehr</p>', '<p>Text <span class="badge"></span> mehr</p>'];
        yield 'marker in ::after' => ["<div>\n  <label class=\"required\">\n    Name\n  </label>\n</div>", '<div><label class="required"> Name </label></div>'];
        yield 'whitespace at the edges of a block still goes' => ["<li>\n  <a href=\"/\">Start</a>\n</li>", '<li><a href="/">Start</a></li>'];
        yield 'space before block end is dropped' => ['<p>Text <b>fett</b> </p>', '<p>Text <b>fett</b></p>'];
        yield 'br is a line break' => ["<p>Zeile 1 <br>\n   Zeile 2</p>", '<p>Zeile 1<br>Zeile 2</p>'];
        yield 'gap between images stays' => ['<p><img src=a.png> <img src=b.png></p>', '<p><img src=a.png> <img src=b.png></p>'];
        yield 'label and checkbox' => ['<label><input type=checkbox> Merken</label>', '<label><input type=checkbox> Merken</label>'];
        yield 'button content is trimmed' => ['Klick <button>  OK  </button> hier', 'Klick <button>OK</button> hier'];
        yield 'list items' => ["<ul>\n  <li> a </li>\n  <li> b </li>\n</ul>", '<ul><li>a</li><li>b</li></ul>'];
        yield 'tags are normalized' => ["<a\n   href=\"x\"\n   class=\"y\"  >Link</a >", '<a href="x" class="y">Link</a>'];
        yield 'nbsp is content' => ["<p>\u{00A0}</p><p>CHF\u{00A0}100  </p>", "<p>\u{00A0}</p><p>CHF\u{00A0}100</p>"];
        yield 'narrow nbsp is content' => ["<p>1\u{202F}000</p>", "<p>1\u{202F}000</p>"];
        yield 'invalid utf-8 is kept' => ["<p>Gr\xFCezi   Z\xFCrich</p>", "<p>Gr\xFCezi Z\xFCrich</p>"];
        yield 'hidden input is invisible' => ['a <input type=hidden name=x> b', 'a <input type=hidden name=x>b'];
        yield 'script between words' => ['a <script>x()</script> b', 'a <script>x()</script>b'];
        yield 'svg whitespace' => ["<svg>\n  <g>\n    <path d=\"M0 0\"/>\n  </g>\n  <text> a  b </text>\n</svg>", '<svg><g><path d="M0 0"/></g><text>a b</text></svg>'];
        yield 'literal < in text' => ['<p>a < b</p>', '<p>a < b</p>'];
        yield 'doctype' => ["<!DOCTYPE   html>\n<html>\n<head></head></html>", '<!DOCTYPE html><html><head></head></html>'];
        yield 'title is trimmed like document.title' => ["<title>\n  Produkte  –  Shop\n</title>", '<title>Produkte – Shop</title>'];
        // protected content
        yield 'pre stays' => ["<pre>  a\n    b  </pre>", "<pre>  a\n    b  </pre>"];
        yield 'textarea stays' => ["<textarea>  a\n  <!-- c --> </textarea>", "<textarea>  a\n  <!-- c --> </textarea>"];
        yield 'short pre contents are independent' => ['<pre>x  y</pre><pre>a</pre>', '<pre>x  y</pre><pre>a</pre>'];
        yield 'attribute values stay' => ["<input value=\"a  b\nc\" data-x='  y  '>", "<input value=\"a  b\nc\" data-x='  y  '>"];
        yield 'class is a token list' => ["<p class=\"\n  a\n  b \">x</p>", '<p class="a b">x</p>'];
        yield 'style attribute is css' => ["<p style=\"color:  red;\n margin: 0 /* c */\">x</p>", '<p style="color: red; margin: 0">x</p>'];
        yield 'multi-line alpine attribute' => ["<div x-data=\"{\n    open: false, // c\n    go() {}\n}\">", "<div x-data=\"{\nopen: false, // c\ngo() {}\n}\">"];
        yield 'template literal in attribute' => ["<div x-text=\"`\n  a`\">", "<div x-text=\"`\n  a`\">"];
        yield 'non-js script stays' => ["<script type=\"text/template\">\n  <b> x </b>\n</script>", "<script type=\"text/template\">\n  <b> x </b>\n</script>"];
        yield 'trailing slashes stay by default' => ['<br /><img src=a />', '<br/><img src=a />'];
        // comments
        yield 'comments are removed' => ['<p>a<!-- Kommentar -->b</p>', '<p>ab</p>'];
        yield 'comment between words' => ['<p>a <!-- Kommentar --> b</p>', '<p>a b</p>'];
        yield 'short comments are hydration markers' => ['<p>A</p><!-- --><p>B</p><!-- Ende -->', '<p>A</p><!-- --><p>B</p>'];
        yield 'react markers' => ['<h1>Hallo <!-- -->Max</h1><!--$--><p>x</p><!--/$-->', '<h1>Hallo <!-- -->Max</h1><!--$--><p>x</p><!--/$-->'];
        yield 'vue markers' => ['<div><!--[--><p>a</p><!--]--><!----><!--teleport start--><!--teleport end--></div>', '<div><!--[--><p>a</p><!--]--><!----><!--teleport start--><!--teleport end--></div>'];
        yield 'lit markers' => ['<x-a><!--lit-part abc=--><!--lit-node 0--><b>x</b><!--/lit-part--></x-a>', '<x-a><!--lit-part abc=--><!--lit-node 0--><b>x</b><!--/lit-part--></x-a>'];
        yield 'knockout and livewire' => ['<!-- ko if: a --><b>x</b><!-- /ko --><!-- Livewire Component wire-end:1 -->', '<!-- ko if: a --><b>x</b><!-- /ko --><!-- Livewire Component wire-end:1 -->'];
        yield 'conditional comments' => ['<!--[if mso]><table><![endif]--><!--[if !mso]><!--><p>x</p><!--<![endif]-->', '<!--[if mso]><table><![endif]--><!--[if !mso]><!--><p>x</p><!--<![endif]-->'];
        yield 'comment ending in ]' => ['<!-- Notiz ]--><p>wichtig</p><!-- Ende -->', '<p>wichtig</p>'];
        yield 'comment closed with --!>' => ['<p>a<!-- Notiz --!>b</p>', '<p>ab</p>'];
        yield 'unterminated comment' => ['<p>a</p><!-- offen', '<p>a</p><!-- offen'];
        yield 'comments inside raw text stay' => ["<script>\nvar s = '<!-- x -->';\n</script><textarea><!-- y --></textarea>", "<script>var s = '<!-- x -->';</script><textarea><!-- y --></textarea>"];
        // scripts and styles
        yield 'script indentation' => ["<script>\n    if (a) {\n        b(); // c\n    }\n</script>", "<script>if (a) {\nb(); // c\n}</script>"];
        yield 'template literal keeps indentation' => ["<script>\n    const t = `\n        x`;\n</script>", "<script>const t = `\n        x`;</script>"];
        yield 'script comments stay by default' => ["<script>\n/* a */ x(); // b\n</script>", '<script>/* a */ x(); // b</script>'];
        yield 'json' => ["<script type=\"application/ld+json\">\n    {\n        \"a\": \"b  c\"\n    }\n</script>", "<script type=\"application/ld+json\">{\n\"a\": \"b  c\"\n}</script>"];
        yield 'style' => ["<style>\n  /* c */\n  a::after { content: \"x  y\" }\n  p  { margin: 1px/**/2px }\n  /*! keep */\n</style>", '<style>a::after { content: "x  y" } p { margin: 1px/**/2px } /*! keep */</style>'];
    }

    #[DataProvider('defaults')]
    public function testDefaults(string $html, string $expected): void
    {
        self::assertSame($expected, (new HtmlMin())->failSafe(false)->minify($html));
        $this->assertSemanticallyIdentical($html, $expected);
    }

    /** @return iterable<string, array{0: \Closure(HtmlMin): HtmlMin, 1: string, 2: string}> */
    public static function options(): iterable
    {
        $quotes = static fn (HtmlMin $m): HtmlMin => $m->removeAttributeQuotes();
        yield 'quotes: simple values' => [$quotes, '<a href="/x" class="nav" title="a b" data-x="">x</a>', '<a href=/x class=nav title="a b" data-x>x</a>'];
        yield 'quotes: special characters' => [$quotes, '<a data-a="x=y" data-b="it\'s" data-c="<b>" data-d="`x`">x</a>', '<a data-a="x=y" data-b="it\'s" data-c="<b>" data-d="`x`">x</a>'];
        yield 'quotes: slash before self-closing' => [$quotes, '<img src="/a/" />', '<img src=/a/ />'];

        $booleans = static fn (HtmlMin $m): HtmlMin => $m->collapseBooleanAttributes();
        yield 'booleans' => [$booleans, '<input type="checkbox" checked="checked" disabled=""><option selected="selected">a</option>', '<input type="checkbox" checked disabled><option selected>a</option>'];
        yield 'booleans: not on custom elements' => [$booleans, '<my-el disabled="false" open="no"></my-el>', '<my-el disabled="false" open="no"></my-el>'];
        yield 'booleans: hidden and draggable are not boolean' => [$booleans, '<div hidden="until-found" draggable="true">x</div>', '<div hidden="until-found" draggable="true">x</div>'];

        $types = static fn (HtmlMin $m): HtmlMin => $m->removeTypeAttributes();
        yield 'types' => [$types, '<script type="text/javascript">x()</script><style type="text/css">a{}</style><link rel="stylesheet" type="text/css" href="a.css">', '<script>x()</script><style>a{}</style><link rel="stylesheet" href="a.css">'];
        yield 'types: module, json and icons stay' => [$types, '<script type="module">x()</script><script type="application/json">{}</script><link rel="icon" type="image/png" href="i.png">', '<script type="module">x()</script><script type="application/json">{}</script><link rel="icon" type="image/png" href="i.png">'];

        $empty = static fn (HtmlMin $m): HtmlMin => $m->removeEmptyAttributes();
        yield 'empty attributes' => [$empty, '<p class="" id=" " style="">x</p>', '<p>x</p>'];
        yield 'empty attributes with meaning stay' => [$empty, '<img src=a alt=""><input value=""><p title="" lang="">x</p>', '<img src=a alt=""><input value=""><p title="" lang="">x</p>'];

        $slashes = static fn (HtmlMin $m): HtmlMin => $m->removeTrailingSlashes();
        yield 'trailing slashes' => [$slashes, '<br /><img src="a" /><svg><circle r="1"/></svg>', '<br><img src="a"><svg><circle r="1"/></svg>'];
        yield 'trailing slash after unquoted value' => [$slashes, '<img src=/a/b/>', '<img src=/a/b/>'];

        $tags = static fn (HtmlMin $m): HtmlMin => $m->removeOptionalTags();
        yield 'optional tags: document' => [$tags, '<!DOCTYPE html><html><head><title>T</title></head><body><p>x</p></body></html>', '<!DOCTYPE html><title>T</title><p>x'];
        yield 'optional tags: attributes keep tags' => [$tags, '<!DOCTYPE html><html lang="de"><head></head><body class="x"><p>x</p></body></html>', '<!DOCTYPE html><html lang="de"><body class="x"><p>x'];
        yield 'optional tags: lists' => [$tags, '<ul><li>a</li><li>b</li></ul><dl><dt>a</dt><dd>b</dd></dl>', '<ul><li>a<li>b</ul><dl><dt>a<dd>b</dl>'];
        yield 'optional tags: tables' => [$tags, '<table><thead><tr><th>h</th></tr></thead><tbody><tr><td>1</td><td>2</td></tr></tbody></table>', '<table><thead><tr><th>h<tbody><tr><td>1<td>2</table>'];
        yield 'optional tags: implicit tbody' => [$tags, '<table><tr><td>1</td></tr><tbody><tr><td>2</td></tr></tbody></table>', '<table><tr><td>1</tr><tbody><tr><td>2</table>'];
        yield 'optional tags: select' => [$tags, '<select><option>a</option><optgroup label=g><option>b</option></optgroup></select>', '<select><option>a<optgroup label=g><option>b</select>'];
        yield 'optional tags: </p> before inline stays' => [$tags, '<div><p>a</p><span>b</span></div>', '<div><p>a</p><span>b</span></div>'];
        yield 'optional tags: </p> in <a> stays' => [$tags, '<a href=x><p>a</p></a>', '<a href=x><p>a</p></a>'];
        yield 'optional tags: </p> before table needs a doctype' => [$tags, '<p>a</p><table><tr><td>x</td></tr></table>', '<p>a</p><table><tr><td>x</table>'];
        yield 'optional tags: comment keeps tag' => [$tags, '<ul><li>a</li><!--[if x]>y<![endif]--><li>b</li></ul>', '<ul><li>a</li><!--[if x]>y<![endif]--><li>b</ul>'];

        $scriptComments = static fn (HtmlMin $m): HtmlMin => $m->removeScriptComments();
        yield 'script comments' => [$scriptComments, "<script>\n// a\nx(); // b\n/* c */ y(/* d */1);\n/*! keep */\n//# sourceMappingURL=a.map\n</script>", "<script>x();\ny(1);\n/*! keep */\n//# sourceMappingURL=a.map</script>"];
        yield 'script comments: multi-line comment is a line break' => [$scriptComments, "<script>return /*\n*/ x</script>", "<script>return\nx</script>"];
        yield 'script comments: a/**/b' => [$scriptComments, '<script>a/**/b</script>', '<script>a b</script>'];

        $conservative = static fn (HtmlMin $m): HtmlMin => $m->removeWhitespaceAroundBlocks(false);
        yield 'conservative' => [$conservative, "<div>\n  <p> a </p>\n</div>", '<div> <p> a </p> </div>'];

        $lines = static fn (HtmlMin $m): HtmlMin => $m->preserveLineBreaks();
        yield 'line breaks' => [$lines, "<div>\n    <p>a   b</p>\n    <p>c\n       d</p>\n</div>", "<div>\n<p>a b</p>\n<p>c\nd</p>\n</div>"];

        $noComments = static fn (HtmlMin $m): HtmlMin => $m->removeComments(false);
        yield 'keep comments' => [$noComments, '<p>a <!-- Notiz --> b</p><style>/* c */ a{}</style>', '<p>a <!-- Notiz -->b</p><style>/* c */ a{}</style>'];

        $custom = static fn (HtmlMin $m): HtmlMin => $m->keepCommentsStartingWith('google_ad_section');
        yield 'custom kept comments' => [$custom, '<!-- google_ad_section_start --><p>x</p><!-- weg -->', '<!-- google_ad_section_start --><p>x</p>'];
    }

    /** @param \Closure(HtmlMin): HtmlMin $configure */
    #[DataProvider('options')]
    public function testOptions(\Closure $configure, string $html, string $expected): void
    {
        self::assertSame($expected, $configure((new HtmlMin())->failSafe(false))->minify($html));
        $this->assertSemanticallyIdentical($html, $expected);
    }

    public function testOnlyIfDoctype(): void
    {
        $minifier = (new HtmlMin())->onlyIfDoctype();

        self::assertSame("<div>\n  <p>x</p>\n</div>", $minifier->minify("<div>\n  <p>x</p>\n</div>"));
        // the BOM stays: without a charset header browsers detect the encoding from it
        self::assertSame("\xEF\xBB\xBF<!DOCTYPE html><p>x</p>", $minifier->minify("\xEF\xBB\xBF <!-- banner -->\n<!DOCTYPE html>\n<p>x</p>"));
    }

    public function testNoStateIsKeptBetweenCalls(): void
    {
        $minifier = new HtmlMin();
        $minifier->minify("<pre>\n</pre><textarea>1</textarea><p class=x>a</p>");

        self::assertSame('<div><p>text</p></div>', $minifier->minify("<div>\n\n   <p>\n   text\n   </p>\n</div>"));
    }

    public function testEmptyInput(): void
    {
        self::assertSame('', (new HtmlMin())->minify(''));
        self::assertSame('', (new HtmlMin())->minify("  \n "));
    }

    public function testLargeElementsAreHandled(): void
    {
        $json = str_repeat('{"id":123456,"name":"abcdef"},', 50000);
        $html = "<script>\nvar a = 1; // c\nvar b = 2;\n</script><script type=\"application/json\">[$json{}]</script><pre>".str_repeat("line  \n", 200000).'</pre>';

        $out = (new HtmlMin())->failSafe(false)->minify($html);

        self::assertStringStartsWith("<script>var a = 1; // c\nvar b = 2;</script>", $out);
        self::assertStringContainsString(str_repeat("line  \n", 200000), $out);
    }

    private function assertSemanticallyIdentical(string $in, string $out): void
    {
        if (SemanticDiff::isAvailable()) {
            $diffs = SemanticDiff::compare($in, $out, false, true);
            self::assertSame([], $diffs, SemanticDiff::format($diffs));
        }
    }
}
