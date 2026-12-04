<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Tests\Benchmark;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Vivace\HtmlMin\HtmlMin;
use Vivace\HtmlMin\Tests\Support\Profiles;
use Vivace\HtmlMin\Tests\Support\SemanticDiff;

/**
 * Compares speed, output size and correctness with voku/html-min and abordage/html-min on a synthetic
 * template page and on the downloaded real-world pages (`composer pages:fetch`).
 *
 * Run with `composer benchmark`. The table is printed to STDERR and written to build/benchmark.md.
 */
#[Group('benchmark')]
final class PerformanceComparisonTest extends TestCase
{
    /** Minimum measuring time per minifier and document; at least 3, at most 25 runs. */
    private const BUDGET_MS = 300.0;

    public function testCompareWithOtherMinifiers(): void
    {
        $minifiers = self::minifiers();
        $documents = self::documents();
        $results = [];
        foreach ($documents as $name => $html) {
            foreach ($minifiers as $label => $minify) {
                $results[$name][$label] = self::measure($minify, $html);
            }
        }

        $report = self::report($documents, $results, array_keys($minifiers));
        fwrite(\STDERR, "\n".$report."\n");
        if (!is_dir(__DIR__.'/../../build')) {
            mkdir(__DIR__.'/../../build');
        }
        file_put_contents(__DIR__.'/../../build/benchmark.md', $report);

        $total = static fn (string $label): float => array_sum(array_map(static fn (array $r): float => $r[$label]['ms'], $results));
        foreach (['vivace (default)', 'vivace (all options)'] as $label) {
            foreach ($results as $name => $r) {
                self::assertSame(0, $r[$label]['diffs'] ?? 0, "$label changes the meaning of $name");
            }
            self::assertLessThan($total('voku/html-min'), $total($label), "$label should be faster than voku/html-min");
        }
    }

    /** @return array<string, \Closure(string): string> fresh instances per call: abordage keeps state between calls */
    private static function minifiers(): array
    {
        return [
            'vivace (default)' => static fn (string $html): string => (new HtmlMin())->minify($html),
            'vivace (all options)' => static fn (string $html): string => Profiles::create(Profiles::ALL_OPTIONS)->minify($html),
            'abordage/html-min' => static fn (string $html): string => (new \Abordage\HtmlMin\HtmlMin())->findDoctypeInDocument(false)->minify($html),
            'voku/html-min' => static fn (string $html): string => (new \voku\helper\HtmlMin())->minify($html),
        ];
    }

    /** @return array<string, string> */
    private static function documents(): array
    {
        $documents = ['synthetic template page' => self::syntheticPage()];
        foreach (glob(__DIR__.'/../pages/*.html') ?: [] as $file) {
            $documents[basename($file, '.html')] = (string) file_get_contents($file);
        }

        return $documents;
    }

    /**
     * @param \Closure(string): string $minify
     *
     * @return array{ms: float, bytes: int, diffs: ?int}
     */
    private static function measure(\Closure $minify, string $html): array
    {
        $out = $minify($html); // warm-up
        $times = [];
        $spent = 0.0;
        while (\count($times) < 3 || ($spent < self::BUDGET_MS && \count($times) < 25)) {
            $start = hrtime(true);
            $minify($html);
            $ms = (hrtime(true) - $start) / 1e6;
            $times[] = $ms;
            $spent += $ms;
        }
        sort($times);

        return [
            'ms' => $times[intdiv(\count($times), 2)],
            'bytes' => \strlen($out),
            'diffs' => SemanticDiff::isAvailable() ? \count(SemanticDiff::compare($html, $out, false, true)) : null,
        ];
    }

    /**
     * @param array<string, string>                                                   $documents
     * @param array<string, array<string, array{ms: float, bytes: int, diffs: ?int}>> $results
     * @param list<string>                                                            $labels
     */
    private static function report(array $documents, array $results, array $labels): string
    {
        $lines = [
            '## HTML minifier comparison (PHP '.\PHP_VERSION.')',
            '',
            'Median time per document, output size (reduction) and semantic differences found by the HTML5 parser (0 = identical document).',
            '',
            '| Document | Size | '.implode(' | ', $labels).' |',
            '|---|---:|'.str_repeat('---:|', \count($labels)),
        ];
        $ms = array_fill_keys($labels, 0.0);
        $bytes = array_fill_keys($labels, 0);
        $diffs = array_fill_keys($labels, 0);
        $inTotal = 0;
        foreach ($results as $name => $r) {
            $in = \strlen($documents[$name]);
            $inTotal += $in;
            $cells = [];
            foreach ($labels as $label) {
                $m = $r[$label];
                $ms[$label] += $m['ms'];
                $bytes[$label] += $m['bytes'];
                $diffs[$label] += $m['diffs'] ?? 0;
                $cells[] = \sprintf('%.1f ms · %s (−%.0f%%) · %s', $m['ms'], self::kb($m['bytes']), 100 - 100 * $m['bytes'] / max(1, $in), null === $m['diffs'] ? 'n/a' : (0 === $m['diffs'] ? '✓' : "✗ {$m['diffs']}"));
            }
            $lines[] = "| $name | ".self::kb($in).' | '.implode(' | ', $cells).' |';
        }
        $cells = [];
        foreach ($labels as $label) {
            $cells[] = \sprintf('**%.0f ms** · %.1f MB/s · −%.1f%% · %s', $ms[$label], $inTotal / 1048576 / max(0.001, $ms[$label] / 1000), 100 - 100 * $bytes[$label] / max(1, $inTotal), 0 === $diffs[$label] ? '✓' : "✗ {$diffs[$label]}");
        }
        $lines[] = '| **Total** | '.self::kb($inTotal).' | '.implode(' | ', $cells).' |';

        return implode("\n", $lines)."\n";
    }

    private static function kb(int $bytes): string
    {
        return \sprintf('%.0f KB', $bytes / 1024);
    }

    /** A page as a template engine renders it: nested indentation, comments, inline assets, forms, tables. */
    private static function syntheticPage(): string
    {
        $block = <<<'HTML'
                    <!-- product card (partials/card.html.twig) -->
                    <article class="card
                                    card--product">
                        <h2 class="card__title">  Produkt   <em>Nummer</em>  </h2>
                        <p>
                            Beschreibung mit <b>fett</b> und <a href="/p/1">Link</a>.
                            Preis: CHF 1’234.50
                        </p>
                        <ul>
                            <li> Merkmal eins </li>
                            <li> Merkmal zwei </li>
                        </ul>
                        <form action="/cart" method="post">
                            <input type="hidden" name="id" value="1">
                            <label><input type="checkbox" name="gift" checked="checked"> Geschenk</label>
                            <button type="submit" class="btn">  In den Warenkorb  </button>
                        </form>
                        <table>
                            <tr><th> Grösse </th><td> M </td></tr>
                        </table>
                        <script>
                            // track impression
                            window.dataLayer.push({ event: 'impression', id: 1 });
                        </script>
                    </article>

            HTML;

        return "<!DOCTYPE html>\n<html lang=\"de\">\n    <head>\n        <meta charset=\"utf-8\">\n        <title> Shop </title>\n"
            ."        <style>\n            /* layout */\n            .card { margin: 0 0 1rem; }\n        </style>\n    </head>\n"
            ."    <body>\n        <main>\n".str_repeat($block, 60)."        </main>\n    </body>\n</html>\n";
    }
}
