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
use Vivace\HtmlMin\Tests\Support\Profiles;
use Vivace\HtmlMin\Tests\Support\SemanticDiff;

/**
 * Random documents built from the tricky bits (short comments, protected elements with short or
 * whitespace-only content, script attributes with // comments, NBSP, SVG, unquoted values, ...),
 * compared against the HTML5 parser. Deterministic: every profile uses the same seeds.
 */
final class FuzzTest extends TestCase
{
    private const DOCUMENTS = 300;

    private const WS = ['', ' ', '  ', "\n", "\n    ", "\t", " \n "];
    private const TEXT = ['Hallo', 'Welt', 'a', '1', "CHF\u{00A0}100", "\u{00A0}", 'x  y', 'a < b', 'Grüezi', "1\u{202F}000", '&nbsp;', '&lt;b&gt;'];
    private const INLINE = ['b', 'i', 'span', 'a', 'em', 'code', 'label', 'custom-el'];

    /** @return iterable<string, array{0: string, 1: bool}> */
    public static function runs(): iterable
    {
        foreach (Profiles::names() as $profile) {
            yield "$profile, valid markup" => [$profile, true];
            yield "$profile, sloppy markup" => [$profile, false];
        }
    }

    #[DataProvider('runs')]
    public function testRandomDocuments(string $profile, bool $valid): void
    {
        if (!SemanticDiff::isAvailable()) {
            self::markTestSkipped('Needs the HTML5 parser of PHP 8.4 (Dom\HTMLDocument).');
        }
        mt_srand($valid ? 42 : 4242);
        $minifier = Profiles::create($profile);
        for ($n = 0; $n < self::DOCUMENTS; ++$n) {
            $html = '';
            for ($k = mt_rand(2, 8); $k > 0; --$k) {
                $html .= $this->fragment(0, false, $valid);
            }
            $out = $minifier->minify($html);

            // Misnested markup lets the parser clone formatting elements just to hold whitespace.
            $diffs = SemanticDiff::compare($html, $out, !$valid, Profiles::removesScriptComments($profile));
            self::assertSame([], $diffs, "Input:\n$html\n\nOutput:\n$out\n\n".SemanticDiff::format($diffs));
            $again = $minifier->minify($out);
            if ($valid) {
                self::assertSame($out, $again, "not idempotent:\n$html");
            } else {
                // misnested markup can unlock more optional tags in a second pass, but it must stay equivalent
                $diffs = SemanticDiff::compare($html, $again, true, Profiles::removesScriptComments($profile));
                self::assertSame([], $diffs, "second pass of:\n$html\n\n".SemanticDiff::format($diffs));
            }
        }
    }

    private function fragment(int $depth, bool $inlineOnly, bool $valid): string
    {
        $ws = static fn (): string => self::WS[array_rand(self::WS)];
        $text = static fn (): string => self::TEXT[array_rand(self::TEXT)];
        $r = $depth > 3 ? mt_rand(0, 2) : mt_rand(0, 23);
        if ($inlineOnly && \in_array($r, [6, 7, 8, 11, 13, 15, 16, 18, 19, 20, 21, 22, 23], true)) {
            $r = [0, 3, 9, 10, 12, 14, 17][mt_rand(0, 6)];
        }
        $blocks = $valid ? ['div', 'section', 'li', 'p'] : ['p', 'div', 'li', 'section', 'h2', 'td', 'tr', 'option', 'dd'];

        switch ($r) {
            case 0:
            case 1:
                return $ws().$text().$ws();
            case 2:
                return ['<!---->', '<!-- -->', '<!--$-->', '<!--x-->', '<!-- normal comment -->', '<!--[if mso]><b>x</b><![endif]-->', '<!-- a ]-->', '<!--lit-part x-->'][mt_rand(0, 7)];
            case 3:
            case 4:
            case 5:
                $e = self::INLINE[array_rand(self::INLINE)];

                return "<$e>".$ws().$this->fragment($depth + 1, $valid, $valid).$ws().$this->fragment($depth + 1, $valid, $valid)."</$e>";
            case 6:
            case 7:
                $e = $blocks[array_rand($blocks)];
                $inner = $this->fragment($depth + 1, $valid && 'p' === $e, $valid).$ws().$this->fragment($depth + 1, $valid && 'p' === $e, $valid);
                if ('li' === $e && $valid) {
                    return '<ul>'.$ws()."<li>$inner</li>".$ws().'<li>x</li></ul>';
                }

                return "<$e>".$ws().$inner.($valid || mt_rand(0, 1) ? "</$e>" : '').$ws();
            case 8:
                return '<pre>'.$ws().$text().$ws().$text().'</pre>';
            case 9:
                return '<textarea>'.['', '1', 'a', ' ', "x  y\n z", '<!-- c -->'][mt_rand(0, 5)].'</textarea>';
            case 10:
                return '<script>'.['', "\n        ", "\nvar a = 1; // c\nvar b = 2;\n", '1', "\n  if (a<b) x(`\n   t`);\n"][mt_rand(0, 4)].'</script>';
            case 11:
                return '<style>'.["\n p { color: red }\n", "\n a::after { content: \"x  y\" }\n", "<!--\n b{} \n-->", '/* c */ a{b:c}'][mt_rand(0, 3)].'</style>';
            case 12:
                return '<input type=hidden value="'.['a  b', "x\ny", ' ', ''][mt_rand(0, 3)].'">';
            case 13:
                return '<div x-data="{ open: false, // toggle'."\n".' init() {} }" class="  a  b " style="color:  red /* c */">'.$this->fragment($depth + 1, false, $valid).'</div>';
            case 14:
                return '<img src=/img/'.mt_rand(0, 9).'/>'.$ws();
            case 15:
                return '<br>'.$ws();
            case 16:
                return '<svg viewBox="0 0 10 10">'.$ws().'<metadata/>'.$ws().'<circle r="5"/>'.$ws().'<text> a  b </text></svg>';
            case 17:
                return '<button type="button" disabled="disabled">'.$ws().$text().$ws().'</button>';
            case 18:
                return '<select>'.$ws().'<option value="A  B" selected="selected">'.$ws().$text().$ws().'</option><option>x</option></select>';
            case 19:
                return '<p title="1 > 2" data-x=\'a  b\' class="">'.$this->fragment($depth + 1, true, $valid).'</p>';
            case 20:
                return '<table>'.$ws().'<thead><tr><th>'.$text().'</th></tr></thead>'.$ws().'<tbody>'.$ws().'<tr>'.$ws().'<td>'.$text().'</td><td>'.$ws().'</td></tr>'.$ws().'</tbody></table>';
            case 21:
                return '<dl>'.$ws().'<dt>'.$text().'</dt>'.$ws().'<dd>'.$text().'</dd></dl>';
            case 22:
                return '<template><p> '.$text().' </p> <b>x</b> </template>'.$ws();
            default:
                return '<link rel=stylesheet type="text/css" href=a.css>'.$ws();
        }
    }
}
