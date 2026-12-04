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

/**
 * Inputs that regex-based minifiers typically break (deleted content, broken scripts, corrupted placeholders,
 * empty output). Each one must survive with default options and with every optimization enabled.
 */
final class RegressionTest extends TestCase
{
    /** @return iterable<string, array{0: string}> */
    public static function inputs(): iterable
    {
        yield 'invalid UTF-8 returned an empty string' => ["<p>Gr\xFCezi   Z\xFCrich</p>"];
        yield 'short protected content corrupted placeholders' => ['<pre>x  y</pre><pre>a</pre><textarea>1</textarea>'];
        yield 'protected content containing other protected content' => ["<pre>b</pre><script>\nvar a = 1; // b\nvar c = 2;\n</script>"];
        yield 'whitespace-only script fragmented other scripts' => ["<script src=x.js>\n        </script><script>\n        // Login\n        login();\n        </script>"];
        yield 'legacy script comment emptied the script' => ["<script type=\"text/javascript\"><!--\nalert('legacy');\n//--></script>"];
        yield 'legacy style comment emptied the style' => ["<style type=\"text/css\"><!--\nbody { color: red }\n--></style><p>x</p>"];
        yield 'comment in textarea was removed' => ['<textarea><!-- Nutzertext --></textarea>'];
        yield 'empty comment swallowed content' => ['<p>A</p><!-- --><p>B wichtig</p><!-- Ende -->'];
        yield 'vue v-if marker swallowed content' => ['<p>A</p><!----><p>B wichtig</p><!-- Ende -->'];
        yield 'react text separator swallowed the page' => ['<h1>Hallo <!-- -->Max</h1><main><p>Inhalt</p></main><!--$?--><template id="B:0"></template><!--/$-->'];
        yield 'comment ending in ] swallowed content' => ['<!-- a ]--><p>wichtig</p><!-- b -->'];
        yield 'alpine x-data with // comment became invalid JS' => ["<div x-data=\"{\n    open: false, // Zustand\n    init() {}\n}\"><button @click=\"open = !open\">x</button></div>"];
        yield 'livewire snapshot checksum broke' => ['<div wire:snapshot="{&quot;data&quot;:{&quot;title&quot;:&quot;Video  Titel&quot;},&quot;checksum&quot;:&quot;1&quot;}" wire:id="a">x</div>'];
        yield 'form values were changed' => ["<input type=hidden name=adr value=\"Bahnhofstr. 1\nCH-8001  Zuerich\"><option value=\"A  B\">A</option>"];
        yield 'nbsp was turned into a space' => ["<p>\u{00A0}</p><p>CHF\u{00A0}1’234.50</p><p>1\u{202F}234\u{202F}567</p>"];
        yield 'inline whitespace was removed' => ['<p><b>Hallo</b> <i>Welt</i></p><p><b>Hallo </b>Welt</p><label><input type=checkbox> Merken</label>'];
        yield 'svg metadata swallowed its siblings' => ['<svg><metadata/><circle r="5"/></svg>'];
        yield 'unquoted value lost its trailing slash' => ['<img src=/img/logo/>'];
    }

    #[DataProvider('inputs')]
    public function testDefaultOptions(string $html): void
    {
        $this->assertSurvives($html, (new HtmlMin())->failSafe(false));
    }

    #[DataProvider('inputs')]
    public function testAllOptions(string $html): void
    {
        $this->assertSurvives($html, (new HtmlMin())->failSafe(false)
            ->removeAttributeQuotes()->removeOptionalTags()->removeTypeAttributes()->collapseBooleanAttributes()
            ->removeEmptyAttributes()->removeScriptComments()->removeTrailingSlashes());
    }

    public function testLivewireSnapshotIsByteIdentical(): void
    {
        $snapshot = '{&quot;data&quot;:{&quot;title&quot;:&quot;Video  Titel&quot;},&quot;checksum&quot;:&quot;1&quot;}';
        $out = (new HtmlMin())->minify("<div wire:snapshot=\"$snapshot\">\n  x\n</div>");

        self::assertStringContainsString("wire:snapshot=\"$snapshot\"", $out);
    }

    private function assertSurvives(string $html, HtmlMin $minifier): void
    {
        $out = $minifier->minify($html);

        self::assertNotSame('', $out);
        self::assertDoesNotMatchRegularExpression('/#[0-9a-f]{32}#/', $out, 'placeholder leaked');
        if (SemanticDiff::isAvailable()) {
            $diffs = SemanticDiff::compare($html, $out, false, true);
            self::assertSame([], $diffs, SemanticDiff::format($diffs));
        }
    }
}
