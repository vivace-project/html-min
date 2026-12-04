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
 * Every fixture and every downloaded real-world page (tests/pages, see `composer pages:fetch`)
 * is minified with every profile; the HTML5 parser must see the same document before and after.
 */
final class SemanticTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> */
    public static function documents(): iterable
    {
        $files = array_merge(
            glob(__DIR__.'/fixtures/*.html') ?: [],
            glob(__DIR__.'/pages/*.html') ?: []
        );
        foreach ($files as $file) {
            foreach (Profiles::names() as $profile) {
                yield basename(\dirname($file)).'/'.basename($file)." [$profile]" => [$file, $profile];
            }
        }
    }

    #[DataProvider('documents')]
    public function testDocumentIsSemanticallyIdentical(string $file, string $profile): void
    {
        if (!SemanticDiff::isAvailable()) {
            self::markTestSkipped('Needs the HTML5 parser of PHP 8.4 (Dom\HTMLDocument).');
        }
        $html = (string) file_get_contents($file);
        $minifier = Profiles::create($profile);

        $out = $minifier->minify($html);

        $diffs = SemanticDiff::compare($html, $out, false, Profiles::removesScriptComments($profile));
        self::assertSame([], $diffs, SemanticDiff::format($diffs));
        self::assertLessThanOrEqual(\strlen($html), \strlen($out));
    }

    #[DataProvider('documents')]
    public function testMinificationIsIdempotent(string $file, string $profile): void
    {
        $minifier = Profiles::create($profile);
        $once = $minifier->minify((string) file_get_contents($file));

        self::assertSame($once, $minifier->minify($once));
    }
}
