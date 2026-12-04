<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Tests\Bridge;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Vivace\HtmlMin\Bridge\Twig\HtmlMinExtension;

final class HtmlMinExtensionTest extends TestCase
{
    public function testApplyBlock(): void
    {
        $html = $this->render("{% apply html_min %}\n<ul>\n    {% for n in names %}\n    <li> {{ n }} </li>\n    {% endfor %}\n</ul>\n{% endapply %}", ['names' => ['Anna', 'Beat']]);

        self::assertSame('<ul><li>Anna</li><li>Beat</li></ul>', $html);
    }

    public function testValuesAreStillEscaped(): void
    {
        $html = $this->render('{% apply html_min %}<p> {{ value }} </p>{% endapply %}|{{ value|html_min }}', ['value' => '<script>alert(1)</script>']);

        self::assertSame('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>|&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    /** @param array<string, mixed> $context */
    private function render(string $template, array $context): string
    {
        $twig = new Environment(new ArrayLoader(['t' => $template]), ['autoescape' => 'html']);
        $twig->addExtension(new HtmlMinExtension());

        return $twig->render('t', $context);
    }
}
